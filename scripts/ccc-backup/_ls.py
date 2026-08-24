LS = 'DATA-VM-TEST.CAFECACAO.CI'

def openquery(cur, sql):
    """Exécute une requête SUR le serveur distant et renvoie des dicts.

    Les apostrophes sont doublées ici, une seule fois : la requête voyage dans
    un littéral SQL. Les requêtes appelantes s'écrivent donc normalement.
    """
    lit = ' '.join(sql.split()).replace("'", "''")
    cur.execute(f"SELECT * FROM OPENQUERY([{LS}], '{lit}')")
    cols = [d[0] for d in cur.description]
    return [dict(zip(cols, r)) for r in cur.fetchall()]
