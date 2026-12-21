#!/usr/bin/env python3
"""Export the stops of one station from the archive piebro/deutsche-bahn-data, one JSON file per month.

Sources:
  --duckdb FILE   local database of the pre-analysis (table smue, already filtered to the station)
  --month YYYY-MM monthly parquet file on Hugging Face (repeatable); HF_TOKEN is used if set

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

MONTH = "strftime(coalesce(departure_planned_time, arrival_planned_time), '%Y-%m')"


def select(source: str, eva: str) -> str:
    cols = ", ".join(COLUMNS)
    evas = f"'{eva}', '{eva.lstrip('0')}'"
    return f"SELECT {MONTH} AS month, {cols} FROM {source} WHERE eva IN ({evas}) ORDER BY month, id"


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
    args = parser.parse_args()

    if not re.fullmatch(r"[0-9]+", args.eva) or not re.fullmatch(r"[a-z_]+", args.table):
        parser.error("invalid --eva or --table")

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
            found = rows(con, select(f"read_parquet('{HF_URL.format(month=month)}')", args.eva))
            months[month] = [r for m in found.values() for r in m]

    os.makedirs(args.out_dir, exist_ok=True)
    for month, data in sorted(months.items()):
        path = os.path.join(args.out_dir, f"archive-{month}.json")
        with open(path, "w", encoding="utf-8") as fh:
            json.dump({"month": month, "rows": data}, fh, ensure_ascii=False)
        print(f"{path}: {len(data)} rows", file=sys.stderr)
    return 0


if __name__ == "__main__":
    sys.exit(main())
