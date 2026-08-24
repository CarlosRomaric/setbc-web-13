import json, _conn

LS = 'DATA-VM-2.CAFECACAO.CI'

def openquery(cur, catalog, sql):
    lit = sql.replace("'", "''")
    cur.execute(f"SELECT * FROM OPENQUERY([{LS}], '{lit}')")
    cols = [d[0] for d in cur.description]
    return [dict(zip(cols, r)) for r in cur.fetchall()]

out = {}
with _conn.connect() as c, c.cursor() as cur:
    for cat in ('SICOPS', 'SYDORE'):
        rows = openquery(cur, cat, f"""
            SELECT t.TABLE_NAME, c.COLUMN_NAME, c.ORDINAL_POSITION, c.DATA_TYPE,
                   c.CHARACTER_MAXIMUM_LENGTH, c.NUMERIC_PRECISION, c.NUMERIC_SCALE,
                   c.IS_NULLABLE
            FROM {cat}.INFORMATION_SCHEMA.TABLES t
            JOIN {cat}.INFORMATION_SCHEMA.COLUMNS c
              ON c.TABLE_NAME = t.TABLE_NAME AND c.TABLE_SCHEMA = t.TABLE_SCHEMA
            WHERE t.TABLE_TYPE = 'BASE TABLE'
            ORDER BY t.TABLE_NAME, c.ORDINAL_POSITION
        """)
        tables = {}
        for r in rows:
            tables.setdefault(r['TABLE_NAME'], []).append(r)
        out[cat] = tables
        print(f"\n=== {cat} : {len(tables)} tables ===")
        for t, cols in tables.items():
            print(f"  {t:22s} {len(cols):3d} colonnes")

with open('schema.json', 'w') as f:
    json.dump(out, f, indent=1, default=str)
print("\nschéma écrit dans schema.json")
