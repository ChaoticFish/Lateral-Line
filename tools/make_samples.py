#!/usr/bin/env python3
"""Make the made-up HR and budget sample files for Lateral Line. All names, numbers and places are invented."""
import csv, json, random, sys, datetime as dt, os

out = sys.argv[1]
os.makedirs(out, exist_ok=True)
R = random.Random(20261216)

first = "Alex Blake Casey Dana Eli Fran Gale Hollis Indy Jules Kai Lane Mika Noor Oak Perry Quinn Reese Sage Tate Uri Val Wren Xan Yael Zion Avery Briar Cleo Devon Ember Flynn Greer Harper Ivy Jory".split()
last = "Ashby Brook Calloway Dunmore Ellery Fenwick Garrick Hale Ingram Jessup Kestrel Lindqvist Marlow Nash Orsini Pruitt Quill Rowan Stroud Thorne Underhill Vance Whitlock Yarrow Zeller".split()
depts = [("Operations", 95), ("Engineering", 80), ("Information Technology", 45), ("Sales", 60), ("Finance", 40),
         ("Facilities", 30), ("Human Resources", 20), ("Legal", 14), ("Communications", 3)]
titles = {
 "Operations": ["Coordinator", "Analyst", "Supervisor", "Manager", "Specialist"],
 "Engineering": ["Engineer I", "Engineer II", "Senior Engineer", "Lead Engineer", "Technician"],
 "Information Technology": ["Support Analyst", "Systems Administrator", "Developer", "Security Analyst"],
 "Sales": ["Account Executive", "Sales Associate", "Account Manager", "Regional Lead"],
 "Finance": ["Accountant", "Budget Analyst", "Payroll Specialist", "Controller"],
 "Facilities": ["Technician", "Coordinator", "Supervisor"],
 "Human Resources": ["Generalist", "Recruiter", "Benefits Specialist", "Manager"],
 "Legal": ["Paralegal", "Counsel", "Contracts Specialist"],
 "Communications": ["Writer", "Designer", "Manager"],
}
locs = [("Arlington", 40), ("Richmond", 28), ("Frederick", 20), ("Baltimore", 9), ("Remote", 3)]
grades = ["G5", "G6", "G7", "G8", "G9", "G10", "G11", "G12"]
etypes = [("Full-time", 90), ("Part-time", 6), ("Contract", 4)]

def pick(pairs):
    t = sum(w for _, w in pairs); x = R.uniform(0, t)
    for v, w in pairs:
        x -= w
        if x <= 0:
            return v
    return pairs[-1][0]

rows = []
eid = 1001
for d, n in depts:
    for _ in range(n + int(n * 0.18)):  # extra rows are people who have left
        left = len(rows) and False
        hire = dt.date(2005, 1, 1) + dt.timedelta(days=R.randint(0, (dt.date(2026, 11, 30) - dt.date(2005, 1, 1)).days))
        rows.append({"employee_id": f"E{eid}", "name": f"{R.choice(first)} {R.choice(last)}", "department": d,
                     "title": R.choice(titles[d]), "location": pick(locs), "grade": R.choice(grades),
                     "hire_date": hire.isoformat(), "term_date": "", "status": "Active",
                     "employment_type": pick(etypes)})
        eid += 1
# mark about 15% as departed, with a leaving date after the hire date and before Dec 2026
for r in R.sample(rows, int(len(rows) * 0.15)):
    h = dt.date.fromisoformat(r["hire_date"])
    lo = max(h + dt.timedelta(days=60), dt.date(2019, 1, 1))
    if lo >= dt.date(2026, 11, 30):
        continue
    r["term_date"] = (lo + dt.timedelta(days=R.randint(0, (dt.date(2026, 11, 30) - lo).days))).isoformat()
    r["status"] = "Left"
R.shuffle(rows)
rows.sort(key=lambda r: r["employee_id"])
cols = ["employee_id", "name", "department", "title", "location", "grade", "hire_date", "term_date", "status", "employment_type"]
with open(os.path.join(out, "hr_people.csv"), "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=cols); w.writeheader(); w.writerows(rows)

# budget (one row per department, month, category) and actual (one row per transaction)
cats = ["Salaries", "Travel", "Training", "Equipment", "Contracts"]
months = [f"2026-{m:02d}" for m in range(1, 13)]
active = {}
for r in rows:
    if r["status"] == "Active":
        active[r["department"]] = active.get(r["department"], 0) + 1
budget = []
for d, _ in depts:
    n = active.get(d, 1)
    base = {"Salaries": n * 7400, "Travel": n * 130, "Training": n * 85, "Equipment": n * 110, "Contracts": n * 260}
    for m in months:
        for c in cats:
            if d == "Communications" and c == "Equipment":
                continue
            b = round(base[c] * R.uniform(0.92, 1.08), 2)
            budget.append({"fiscal_year": 2026, "department": d, "month": m, "category": c, "budget_amount": f"{b:.2f}"})
with open(os.path.join(out, "budget.csv"), "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=["fiscal_year", "department", "month", "category", "budget_amount"]); w.writeheader(); w.writerows(budget)

vendors = ["Harbor Supply", "Northgate Services", "BlueLine Travel", "Summit Learning", "Orchard IT", "Keystone Rentals", "Tidewater Group"]
actual = []
t = 1
for d, _ in depts:
    n = active.get(d, 1)
    for m in months[:11]:  # December has not happened yet
        y, mo = int(m[:4]), int(m[5:])
        for c in cats + (["Software"] if d in ("Information Technology", "Engineering") else []):
            if d == "Communications" and c == "Equipment":
                continue
            per = {"Salaries": n * 7400, "Travel": n * 130, "Training": n * 85, "Equipment": n * 110, "Contracts": n * 260, "Software": n * 95}[c]
            k = 2 if c == "Salaries" else R.randint(3, 9)
            total = per * R.uniform(0.85, 1.15) * (1.12 if c == "Travel" and mo in (5, 6) else 1)
            cuts = sorted(R.uniform(0.2, 1) for _ in range(k)); s = sum(cuts)
            for x in cuts:
                amt = round(total * x / s, 2)
                day = R.randint(1, 28)
                amount = f"${amt:,.2f}" if R.random() < 0.1 else f"{amt:.2f}"
                actual.append({"txn_id": f"T{t:05d}", "date": dt.date(y, mo, day).isoformat(), "month": m, "department": d,
                               "category": c, "vendor": "Payroll" if c == "Salaries" else R.choice(vendors), "amount": amount})
                t += 1
with open(os.path.join(out, "actual.csv"), "w", newline="") as f:
    w = csv.DictWriter(f, fieldnames=["txn_id", "date", "month", "department", "category", "vendor", "amount"]); w.writeheader(); w.writerows(actual)

offices = [
 {"location": "Arlington", "region": "North", "capacity": 220, "square_feet": 41000, "lease_end": "2029-06-30"},
 {"location": "Richmond", "region": "South", "capacity": 140, "square_feet": 26000, "lease_end": "2028-01-31"},
 {"location": "Frederick", "region": "North", "capacity": 95, "square_feet": 17500, "lease_end": "2027-09-30"},
 {"location": "Baltimore", "region": "North", "capacity": 45, "square_feet": 8200, "lease_end": "2027-03-31"},
 {"location": "Remote", "region": "None", "capacity": 25, "square_feet": 0, "lease_end": None},
]
json.dump({"rows": offices}, open(os.path.join(out, "locations.json"), "w"), indent=1)
print(len(rows), len(budget), len(actual))
