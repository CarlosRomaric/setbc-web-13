#!/usr/bin/env python
"""
Recopie locale, EN LECTURE SEULE, des catalogues SICOPS et SYDORE du Conseil.

    ./.venv/bin/python backup_ccc.py

Ce script n'écrit RIEN côté SQL Server : il n'émet que des SELECT, à travers
OPENQUERY, sur le serveur lié. Toutes les écritures se font dans MySQL en local.

POURQUOI UNE COPIE LOCALE
    Le référentiel du Conseil n'est joignable que par VPN, et chaque requête
    traverse un serveur lié qui n'est pas rapide. Travailler dessus en direct
    rend toute mise au point pénible — et fait porter à un système tiers le coût
    de nos essais. Avec une copie locale, la calibration des départements et
    l'analyse des données se font hors ligne, autant de fois que nécessaire.
"""
import json, sys, pymysql, _conn, _ls

MYSQL = dict(host='127.0.0.1', user='root', charset='utf8mb4', autocommit=False)
LOT = 2000  # lignes par INSERT

def mot_de_passe_mysql():
    import os, re
    with open(os.path.expanduser('~/Herd/setbc/.env')) as f:
        for ligne in f:
            m = re.match(r'^DB_PASSWORD=(.*)$', ligne.strip())
            if m:
                return m.group(1).strip().strip('"').strip("'")
    return ''

def type_mysql(col):
    """Traduit un type SQL Server en type MySQL équivalent."""
    t = col['DATA_TYPE'].lower()
    n = col['CHARACTER_MAXIMUM_LENGTH']
    n = int(n) if n is not None else None

    if t in ('nvarchar', 'varchar'):
        return 'longtext' if n in (None, -1) else f'varchar({n})'
    if t in ('nchar', 'char'):
        # ⚠️ Les colonnes nchar du Conseil sont complétées par des espaces à
        # droite. On garde le type d'origine pour rester fidèle à la source :
        # c'est au code applicatif de faire RTRIM, comme il le fait déjà.
        return 'longtext' if n in (None, -1) else f'char({n})'
    if t in ('text', 'ntext', 'xml'):
        return 'longtext'
    if t in ('image', 'varbinary', 'binary'):
        return 'longblob'
    if t in ('numeric', 'decimal'):
        return f"decimal({col['NUMERIC_PRECISION']},{col['NUMERIC_SCALE']})"
    return {
        'int': 'int', 'bigint': 'bigint', 'smallint': 'smallint',
        'tinyint': 'tinyint', 'bit': 'tinyint(1)', 'real': 'float',
        'float': 'double', 'money': 'decimal(19,4)', 'smallmoney': 'decimal(10,4)',
        'date': 'date', 'time': 'time', 'datetime': 'datetime',
        'datetime2': 'datetime', 'smalldatetime': 'datetime',
        'datetimeoffset': 'varchar(40)', 'uniqueidentifier': 'char(36)',
    }.get(t, 'longtext')

def ddl(table, cols):
    lignes = []
    for c in cols:
        nul = 'NULL' if c['IS_NULLABLE'] == 'YES' else 'NOT NULL'
        lignes.append(f"  `{c['COLUMN_NAME']}` {type_mysql(c)} {nul}")
    corps = ',\n'.join(lignes)
    return (f"CREATE TABLE `{table}` (\n{corps}\n) "
            "ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci")

def main():
    sch = json.load(open('schema.json'))
    my = pymysql.connect(password=mot_de_passe_mysql(), **MYSQL)
    resume = []

    with _conn.connect() as sql, sql.cursor() as cur, my:
        for cat, tables in sch.items():
            base = cat.lower()
            with my.cursor() as mc:
                # On ne touche QUE des bases dédiées, jamais setbc ni setbc_testing.
                mc.execute(f"CREATE DATABASE IF NOT EXISTS `{base}` "
                           "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
            my.commit()

            for table in sorted(tables):
                cols = tables[table]
                noms = [c['COLUMN_NAME'] for c in cols]

                with my.cursor() as mc:
                    mc.execute(f"USE `{base}`")
                    mc.execute(f"DROP TABLE IF EXISTS `{table}`")
                    mc.execute(ddl(table, cols))
                my.commit()

                liste = ', '.join(f'[{n}]' for n in noms)
                try:
                    lignes = _ls.openquery(cur, f"SELECT {liste} FROM {cat}.dbo.[{table}]")
                except Exception as e:
                    resume.append((f'{base}.{table}', 'ILLISIBLE', str(e)[:70]))
                    print(f"  {base}.{table:22s} ILLISIBLE — {str(e)[:70]}")
                    continue

                if lignes:
                    place = ', '.join(['%s'] * len(noms))
                    cible = ', '.join(f'`{n}`' for n in noms)
                    sql_ins = f"INSERT INTO `{table}` ({cible}) VALUES ({place})"
                    with my.cursor() as mc:
                        mc.execute(f"USE `{base}`")
                        for i in range(0, len(lignes), LOT):
                            paquet = [tuple(l[n] for n in noms) for l in lignes[i:i+LOT]]
                            mc.executemany(sql_ins, paquet)
                    my.commit()

                resume.append((f'{base}.{table}', len(lignes), ''))
                print(f"  {base}.{table:22s} {len(lignes):>7,} lignes")

    print("\n=== Récapitulatif ===")
    for nom, n, note in resume:
        print(f"  {nom:32s} {str(n):>10s} {note}")

if __name__ == '__main__':
    main()
