#!/usr/bin/env python3
"""Test-site helper: creates Joomla groups Team and Management, view levels Team and Management
(Team's level includes both groups; Management's only Management), and points the sample
Team and Management Aquariums at them. Run it again after a reinstall to remap the samples.
Usage: setup_access.py <db> <prefix>"""
import subprocess, sys, json
db, pre = sys.argv[1], sys.argv[2]

def sql(q):
    r = subprocess.run(['mysql', '-ull', '-pllpass', '-N', '-B', db, '-e', q], capture_output=True, text=True)
    if r.returncode:
        raise SystemExit(r.stderr)
    return [l.split('\t') for l in r.stdout.splitlines() if l]

def remap(tl, ml):
    sql(f"update {pre}lateralline_aquariums set access={tl} where alias='team'")
    sql(f"update {pre}lateralline_aquariums set access={ml} where alias='management'")
    for t in ('actual', 'budget', 'budget_vs_actual'):
        sql(f"update {pre}lateralline_streams set access={ml} where alias='{t}'")
    # fish that name Joomla's standard level 3 (Special) now name the Management level
    sql(f"update {pre}lateralline_aquariums set spec=replace(spec,'\"access\": 3','\"access\": {ml}')")

if sql(f"select id from {pre}usergroups where title='Team'"):
    # groups and levels exist (a reinstall puts the sample Aquariums back on the standard levels): remap only
    remap(sql(f"select id from {pre}viewlevels where title='Team'")[0][0], sql(f"select id from {pre}viewlevels where title='Management Level'")[0][0])
    print('already set up; sample access remapped'); sys.exit(0)

reg = sql(f"select id from {pre}usergroups where title='Registered'")[0][0]
sql(f"insert into {pre}usergroups (parent_id,lft,rgt,title) values ({reg},0,0,'Team')")
team = sql(f"select id from {pre}usergroups where title='Team'")[0][0]
sql(f"insert into {pre}usergroups (parent_id,lft,rgt,title) values ({reg},0,0,'Management')")
mgr = sql(f"select id from {pre}usergroups where title='Management'")[0][0]
# rebuild the nested set
rows = [(int(a), int(b)) for a, b in sql(f"select id,parent_id from {pre}usergroups order by id")]
kids = {}
for i, p in rows:
    kids.setdefault(p, []).append(i)
n = 0
def walk(i):
    global n
    n += 1; l = n
    for k in kids.get(i, []):
        walk(k)
    n += 1
    sql(f"update {pre}usergroups set lft={l}, rgt={n} where id={i}")
walk(0 if 0 in kids else [i for i, p in rows if p == 0][0])
sql(f"insert into {pre}viewlevels (title,ordering,rules) values ('Team',10,'[{team},{mgr}]')")
sql(f"insert into {pre}viewlevels (title,ordering,rules) values ('Management Level',11,'[{mgr}]')")
tl = sql(f"select id from {pre}viewlevels where title='Team'")[0][0]
ml = sql(f"select id from {pre}viewlevels where title='Management Level'")[0][0]
remap(tl, ml)
print('team group', team, 'mgr group', mgr, 'team level', tl, 'mgmt level', ml)
