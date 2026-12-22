-- SingoldTakt: Schema für den Sammler (MariaDB)
-- Ein Halt = ein Zug an diesem Bahnhof an einem Tag. Die Bahn vergibt dafür eine feste ID.

CREATE TABLE IF NOT EXISTS stops (
    id               VARCHAR(64)  NOT NULL,           -- Halt-ID der Bahn, bleibt über Plan und Änderungen gleich
    eva              VARCHAR(12)  NOT NULL,           -- Bahnhofsnummer
    train_type       VARCHAR(12)  NULL,               -- RE, BRB, ...
    train_number     VARCHAR(12)  NULL,
    train_owner      VARCHAR(12)  NULL,               -- Betreiberkürzel aus dem Feed
    line             VARCHAR(12)  NULL,
    origin           VARCHAR(80)  NULL,               -- erster Bahnhof des geplanten Laufwegs
    destination      VARCHAR(80)  NULL,               -- letzter Bahnhof des geplanten Laufwegs
    platform_planned VARCHAR(8)   NULL,
    platform_changed VARCHAR(8)   NULL,
    arr_planned      DATETIME     NULL,               -- Ortszeit Europe/Berlin
    arr_changed      DATETIME     NULL,
    arr_status       CHAR(1)      NULL,               -- c = ausgefallen, a = zusätzlich, p = wieder geplant
    dep_planned      DATETIME     NULL,
    dep_changed      DATETIME     NULL,
    dep_status       CHAR(1)      NULL,
    first_seen       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_dep (eva, dep_planned),
    KEY idx_arr (eva, arr_planned),
    KEY idx_train (train_type, train_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Protokoll jedes Abrufs, damit Lücken im Sammler sichtbar werden.
CREATE TABLE IF NOT EXISTS fetch_log (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    fetched_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    endpoint    VARCHAR(60)  NOT NULL,
    http_status SMALLINT     NOT NULL,
    stops       INT          NOT NULL DEFAULT 0,
    bytes       INT          NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_time (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Rohantworten der Änderungsabfrage, komprimiert. Sicherheitsnetz, falls der Parser etwas übersieht:
-- daraus lässt sich alles neu einlesen. Nach einigen Wochen Betrieb kann man ältere Zeilen löschen.
CREATE TABLE IF NOT EXISTS raw_changes (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    fetched_at DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
    eva        VARCHAR(12) NOT NULL,
    body_gz    MEDIUMBLOB NOT NULL,
    PRIMARY KEY (id),
    KEY idx_time (fetched_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Auswertung: ein Halt mit Verspätung in Minuten und Ausfall-Kennzeichen.
CREATE OR REPLACE VIEW stops_eval AS
SELECT s.*,
       COALESCE(s.dep_planned, s.arr_planned) AS t,
       (COALESCE(s.dep_status, '') = 'c' OR COALESCE(s.arr_status, '') = 'c') AS canceled,
       CASE
           WHEN s.dep_planned IS NOT NULL AND s.dep_changed IS NOT NULL
               THEN TIMESTAMPDIFF(MINUTE, s.dep_planned, s.dep_changed)
           WHEN s.arr_planned IS NOT NULL AND s.arr_changed IS NOT NULL
               THEN TIMESTAMPDIFF(MINUTE, s.arr_planned, s.arr_changed)
           ELSE 0
       END AS delay_min
FROM stops s;
