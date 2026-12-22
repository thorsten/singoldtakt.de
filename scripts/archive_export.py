#!/usr/bin/env python3
"""Export the stops of one station from the archive piebro/deutsche-bahn-data, one JSON file per month.

Sources:
  --duckdb FILE   local database of the pre-analysis (table smue, already filtered to the station)
  --month YYYY-MM monthly parquet file on Hugging Face (repeatable); HF_TOKEN is used if set

With --hub EVA (only with --month) the export holds the stops at a change station instead (Augsburg Hbf 08000013,
Buchloe 08000057; docs/DECISIONS.md, "Anschluss: Rückblick aus dem Archiv"): regional trains that also stop at the station, that run to München, or that
come from München. The archive has no origin; a ride counts as coming from München if it stops at München Hbf before
the hub. The column origin is then "München Hbf". Files are named archive-hub-EVA-YYYY-MM-N.json, CHUNK rows each.

Times stay as in the archive: local time (Europe/Berlin) without offset. The import converts them to UTC.
Needs: pip install duckdb
"""

import argparse
import json
import os
import re
import sys

import duckdb

HF_URL = "hf://datasets/piebro/deutsche-bahn-data/monthly_processed_data/data-{month}.parquet"

COLUMNS = [
    "id",
    "eva",
    "train_type",
    "train_number",
    "line_number",
    "final_destination_station",
    "delay_in_min",
    "arrival_planned_time",
    "arrival_change_time",
    "departure_planned_time",
    "departure_change_time",
    "arrival_is_canceled",
    "departure_is_canceled",
    "is_additional_stop",
    "is_replacement_train",
]

# Train types of the archive the hub export drops: long-distance trains, special trains (UEX, DZ) and buses. The live
# collector asks Augsburg only for regional trains (REGIONAL_TRAIN, CITY_TRAIN). Rows without a planned time are
# dropped too: the import skips them anyway, and a file of only such rows would fail.
LONG_DISTANCE = ["ICE", "IC", "EC", "ECE", "EN", "NJ", "RJ", "RJX", "FLX", "TGV", "D", "ES", "EST", "WB", "UEX", "DZ", "Bus"]
CHUNK = 2000

MONTH = "strftime(coalesce(departure_planned_time, arrival_planned_time), '%Y-%m')"


def select(source: str, eva: str) -> str:
    cols = ", ".join(COLUMNS)
    return f"SELECT {MONTH} AS month, {cols} FROM {source} WHERE eva IN ({evas(eva)}) ORDER BY month, id"


def evas(eva: str) -> str:
    return f"'{eva}', '{eva.lstrip('0')}'"


def select_hub(source: str, eva: str, hub: str, munich: str) -> str:
    """Stops at the hub that matter for the changes. ride = id without the station number: same ride, same day."""
    cols = ", ".join(f"h.{c}" for c in COLUMNS)
    long_distance = ", ".join(f"'{t}'" for t in LONG_DISTANCE)
    ride = "regexp_replace(id, '-[0-9]+$', '')"
    return f"""
        WITH m AS MATERIALIZED (
            SELECT {", ".join(COLUMNS)}, train_line_station_num, {ride} AS ride FROM {source}
            WHERE eva IN ({evas(eva)}, {evas(hub)}, {evas(munich)})
        ),
        home AS (SELECT DISTINCT ride FROM m WHERE eva IN ({evas(eva)})),
        munich AS (SELECT ride, min(train_line_station_num) AS num FROM m WHERE eva IN ({evas(munich)}) GROUP BY ride),
        h AS (
            SELECT m.*, CASE WHEN munich.num < m.train_line_station_num THEN 'München Hbf' END AS origin
            FROM m LEFT JOIN munich USING (ride)
            WHERE m.eva IN ({evas(hub)}) AND coalesce(m.train_type, '') NOT IN ({long_distance})
              AND coalesce(m.departure_planned_time, m.arrival_planned_time) IS NOT NULL
        )
        SELECT strftime(coalesce(h.departure_planned_time, h.arrival_planned_time), '%Y-%m') AS month, {cols}, h.origin
        FROM h
        WHERE h.ride IN (SELECT ride FROM home)
           OR h.final_destination_station LIKE 'München%'
           OR h.origin IS NOT NULL
        ORDER BY month, h.id
    """


def report(month: str, data: list[dict]) -> None:
    """Counts for checking a hub export by eye: types, rides from München, rides to München."""
    types: dict[str, int] = {}
    for row in data:
        types[row.get("train_type") or "?"] = types.get(row.get("train_type") or "?", 0) + 1
    from_munich = sum(1 for row in data if row.get("origin"))
    to_munich = sum(1 for row in data if (row.get("final_destination_station") or "").startswith("München"))
    print(f"{month}: {len(data)} rows, from München {from_munich}, to München {to_munich}, types {types}", file=sys.stderr)


def rows(con: duckdb.DuckDBPyConnection, sql: str) -> dict[str, list[dict]]:
    result = con.execute(sql)
    names = [d[0] for d in result.description]
    months: dict[str, list[dict]] = {}
    for values in result.fetchall():
        row = dict(zip(names, values))
        month = row.pop("month")
        for key, value in row.items():
            if hasattr(value, "isoformat"):
                row[key] = value.isoformat(timespec="minutes")
        months.setdefault(month, []).append(row)
    return months


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("out_dir")
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument("--duckdb")
    source.add_argument("--month", action="append")
    parser.add_argument("--table", default="smue")
    parser.add_argument("--eva", default="08005444")
    parser.add_argument("--hub", help="EVA of the hub, e.g. 08000013 (Augsburg Hbf); only with --month")
    parser.add_argument("--munich", default="08000261", help="EVA of München Hbf, for the origin of hub rides")
    args = parser.parse_args()

    if not re.fullmatch(r"[0-9]+", args.eva) or not re.fullmatch(r"[a-z_]+", args.table):
        parser.error("invalid --eva or --table")
    if args.hub is not None and (args.duckdb or not re.fullmatch(r"[0-9]+", args.hub + args.munich)):
        parser.error("--hub needs --month and numeric --hub and --munich")

    if args.duckdb:
        con = duckdb.connect(args.duckdb, read_only=True)
        months = rows(con, select(args.table, args.eva))
    else:
        con = duckdb.connect()
        token = os.environ.get("HF_TOKEN", "")
        if token:
            if not re.fullmatch(r"[A-Za-z0-9_-]+", token):
                parser.error("HF_TOKEN has unexpected characters")
            con.execute(f"CREATE SECRET hf (TYPE huggingface, TOKEN '{token}')")
        months = {}
        for month in args.month:
            if not re.fullmatch(r"\d{4}-\d{2}", month):
                parser.error(f"invalid month {month}")
            source_sql = f"read_parquet('{HF_URL.format(month=month)}')"
            sql = (
                select(source_sql, args.eva)
                if args.hub is None
                else select_hub(source_sql, args.eva, args.hub, args.munich)
            )
            found = rows(con, sql)
            months[month] = [r for m in found.values() for r in m]

    os.makedirs(args.out_dir, exist_ok=True)
    if args.hub is not None:
        for month, data in sorted(months.items()):
            report(month, data)
            for part, start in enumerate(range(0, len(data), CHUNK), start=1):
                path = os.path.join(args.out_dir, f"archive-hub-{args.hub.lstrip('0')}-{month}-{part}.json")
                with open(path, "w", encoding="utf-8") as fh:
                    json.dump({"month": month, "rows": data[start : start + CHUNK]}, fh, ensure_ascii=False)
                print(f"{path}: {len(data[start : start + CHUNK])} rows", file=sys.stderr)
        return 0
    for month, data in sorted(months.items()):
        path = os.path.join(args.out_dir, f"archive-{month}.json")
        with open(path, "w", encoding="utf-8") as fh:
            json.dump({"month": month, "rows": data}, fh, ensure_ascii=False)
        print(f"{path}: {len(data)} rows", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
