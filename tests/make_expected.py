#!/usr/bin/env python3
"""Independent numbers for the unit tests, worked out with plain Python from the same sample files."""
import csv, json, sys, collections
d = sys.argv[1]
def num(s):
    s = s.replace("$", "").replace(",", "")
    return float(s)
hr = list(csv.DictReader(open(f"{d}/hr_people.csv")))
bud = list(csv.DictReader(open(f"{d}/budget.csv")))
act = list(csv.DictReader(open(f"{d}/actual.csv")))
e = {}
e["people"] = len(hr)
e["active"] = sum(1 for r in hr if r["status"] == "Active")
e["by_dept_people"] = dict(collections.Counter(r["department"] for r in hr))
e["by_dept_active"] = dict(collections.Counter(r["department"] for r in hr if r["status"] == "Active"))
e["dept_status"] = {f"{r['department']}|{r['status']}": 0 for r in hr}
for r in hr: e["dept_status"][f"{r['department']}|{r['status']}"] += 1
e["budget_total"] = round(sum(num(r["budget_amount"]) for r in bud), 2)
e["actual_total"] = round(sum(num(r["amount"]) for r in act), 2)
e["actual_rows"] = len(act)
e["actual_max"] = max(num(r["amount"]) for r in act)
e["budget_by_dept"] = {}
e["actual_by_dept"] = {}
for r in bud: e["budget_by_dept"][r["department"]] = round(e["budget_by_dept"].get(r["department"], 0) + num(r["budget_amount"]), 2)
for r in act: e["actual_by_dept"][r["department"]] = round(e["actual_by_dept"].get(r["department"], 0) + num(r["amount"]), 2)
bkeys = {(r["department"], r["month"], r["category"]) for r in bud}
e["actual_matched_total"] = round(sum(num(r["amount"]) for r in act if (r["department"], r["month"], r["category"]) in bkeys), 2)
e["actual_unmatched_total"] = round(e["actual_total"] - e["actual_matched_total"], 2)
akeys = {(r["department"], r["month"], r["category"]) for r in act}
e["budget_lines_without_actual"] = sum(1 for r in bud if (r["department"], r["month"], r["category"]) not in akeys)
e["actual_keys_without_budget"] = len(akeys - bkeys)
e["budget_lines"] = len(bud)
e["hires_2025"] = sum(1 for r in hr if r["hire_date"].startswith("2025"))
json.dump(e, open(sys.argv[2], "w"), indent=1)
print("ok", e["people"], e["active"], e["budget_total"], e["actual_total"])
