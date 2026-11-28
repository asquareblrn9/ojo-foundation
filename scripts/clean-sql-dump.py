#!/usr/bin/env python3
"""Make a mysqldump file importable via cPanel phpMyAdmin (shared hosting, MariaDB).

Fixes:
  - removes statements that need SUPER privilege (SQL_LOG_BIN, GTID_PURGED)
  - removes mysqldump's @OLD_* save/restore lines and adds a plain header/footer
    that disables foreign key checks during the import
  - drops every table up front, so stale/incompatible tables from earlier
    attempts cannot break foreign keys (errno 150)
  - moves FOREIGN KEY constraints out of CREATE TABLE into ALTER TABLE
    statements at the end, after all tables and data exist
  - strips DEFINER clauses and MySQL 8-only collations

Usage: python3 scripts/clean-sql-dump.py input.sql [output.sql]
       (default output: <input>-cpanel.sql)
"""
import re
import sys
from pathlib import Path

src = Path(sys.argv[1])
dst = Path(sys.argv[2]) if len(sys.argv) > 2 else src.with_name(src.stem + "-cpanel.sql")
sql = src.read_text(encoding="utf-8")

# 1. Drop privileged / save-restore session lines and any header we added before
drop_line = re.compile(
    r"SQL_LOG_BIN|GTID_PURGED|^-- GTID state|@OLD_|^SET (NAMES|FOREIGN_KEY_CHECKS|UNIQUE_CHECKS|SQL_MODE|TIME_ZONE)\b"
)
sql = "\n".join(l for l in sql.split("\n") if not drop_line.search(l))

# 2. MySQL 8-only bits MariaDB rejects
sql = re.sub(r"/\*!50013 DEFINER=[^*]*\*/ ?|DEFINER=`[^`]*`@`[^`]*` ?", "", sql)
sql = re.sub(r"utf8mb4_0900_[a-z_]+", "utf8mb4_unicode_ci", sql)

# 3. Pull foreign keys out of CREATE TABLE
tables = re.findall(r"^CREATE TABLE `([^`]+)`", sql, re.M)
foreign_keys = []
create_re = re.compile(r"^CREATE TABLE `([^`]+)` \(.*?^\) ENGINE[^\n]*;", re.M | re.S)

def strip_fks(match):
    table = match.group(1)
    kept = []
    for line in match.group(0).split("\n"):
        fk = re.match(r"\s*(CONSTRAINT `[^`]+` FOREIGN KEY .*?),?$", line)
        if fk:
            foreign_keys.append((table, fk.group(1)))
        else:
            kept.append(line)
    # last column/key line before ") ENGINE" must not end with a comma
    kept[-2] = kept[-2].rstrip(",")
    return "\n".join(kept)

sql = create_re.sub(strip_fks, sql)

# 4. Already-moved ALTER TABLE ... ADD CONSTRAINT lines (re-running on a cleaned file)
for t, c in re.findall(r"^ALTER TABLE `([^`]+)` ADD (CONSTRAINT .*?);$", sql, re.M):
    foreign_keys.append((t, c))
sql = re.sub(r"^ALTER TABLE `[^`]+` ADD CONSTRAINT .*?;\n?", "", sql, flags=re.M)
sql = re.sub(r"^-- (Drop every table first|Foreign keys \(added).*\n", "", sql, flags=re.M)
sql = re.sub(r"^DROP TABLE IF EXISTS `[^`]+`;\n", "", sql, flags=re.M)

header = (
    "SET NAMES utf8mb4;\n"
    "SET FOREIGN_KEY_CHECKS = 0;\n"
    "SET UNIQUE_CHECKS = 0;\n"
    "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n"
    "SET TIME_ZONE = '+00:00';\n\n"
    "-- Drop every table first so stale/incompatible tables cannot break foreign keys\n"
    + "".join(f"DROP TABLE IF EXISTS `{t}`;\n" for t in tables)
)
footer = (
    "\n-- Foreign keys (added after all tables exist)\n"
    + "".join(f"ALTER TABLE `{t}` ADD {c};\n" for t, c in dict.fromkeys(foreign_keys))
    + "\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n"
)

body = re.sub(r"\n{3,}", "\n\n", sql).strip("\n")
dst.write_text(header + "\n" + body + "\n" + footer, encoding="utf-8")
print(f"{dst}: {len(tables)} tables, {len(dict.fromkeys(foreign_keys))} foreign keys moved to the end")
