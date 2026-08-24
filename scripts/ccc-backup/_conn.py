"""Connexions SQL Server, en LECTURE SEULE.

Les identifiants ne sont jamais recopiés ici : ils sont lus à la volée depuis
les fichiers .env existants, et n'apparaissent dans aucune sortie.
"""
import os, re, pytds

def _lire(chemin, cles):
    vals = {}
    chemin = os.path.expanduser(chemin)
    if not os.path.exists(chemin):
        return vals
    with open(chemin) as f:
        for ligne in f:
            # On accepte les lignes commentées : le bloc production du .env
            # du projet est commenté puisque l'application tourne en MySQL.
            ligne = ligne.strip().lstrip('#').strip()
            m = re.match(r'^([A-Z_0-9]+)=(.*)$', ligne)
            if m and m.group(1) in cles:
                vals.setdefault(m.group(1), m.group(2).strip().strip('"').strip("'"))
    return vals

def prod():
    """10.100.10.12 — le SQL Server qui porte le serveur lié DATA-VM-2.

    ⚠️ Ses identifiants vivent dans un bloc COMMENTÉ du .env du projet (
    l'application tourne en MySQL en local, ce bloc n'est là que pour mémoire).
    On ne peut donc pas se contenter de chercher « DB_USERNAME= » : la première
    occurrence du fichier est celle de MySQL, active, et vaut « root ». On isole
    le bloc qui suit « DB_CONNECTION=sqlsrv » et on ne lit que celui-là.
    """
    chemin = os.path.expanduser('~/Herd/setbc/.env')
    dans_le_bloc, v = False, {}

    with open(chemin) as f:
        for ligne in f:
            nue = ligne.strip().lstrip('#').strip()

            if nue == 'DB_CONNECTION=sqlsrv':
                dans_le_bloc = True
                continue

            if not dans_le_bloc:
                continue

            m = re.match(r'^(DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|DB_PASSWORD)=(.*)$', nue)
            if m:
                v[m.group(1)] = m.group(2).strip().strip('"').strip("'")
            elif nue and not nue.startswith('DB_'):
                break  # fin du bloc

    return dict(server=v['DB_HOST'], port=int(v.get('DB_PORT', 1433)),
                database=v['DB_DATABASE'], user=v['DB_USERNAME'], password=v['DB_PASSWORD'])

def qual():
    """10.20.30.12, via le tunnel SSH local."""
    v = _lire('~/code/ai_todo/.env', {'SETBC_DATABASE_USER', 'SETBC_DATABASE_PASSWORD'})
    return dict(server='127.0.0.1', port=1433, database='SETBC_CI',
                user=v['SETBC_DATABASE_USER'], password=v['SETBC_DATABASE_PASSWORD'])

def connect(cfg=None, database=None):
    cfg = dict(cfg or prod())
    if database:
        cfg['database'] = database
    return pytds.connect(login_timeout=20, timeout=1800, autocommit=True, **cfg)
