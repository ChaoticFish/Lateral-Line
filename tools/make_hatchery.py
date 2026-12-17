#!/usr/bin/env python3
"""Adds the made-up Hatchery catalog and the Campaign Summary sample file to the sample Aquariums.
Every fish here is a GUESS at what the client may want; each is an ordinary chart or table on the sample data.
Run from the repository root: python3 tools/make_hatchery.py"""
import json, os

S = 'com_lateralline/media/samples'

campaign = [
    {"heading": "Spring Hiring Campaign",
     "body": "Goal: fill the open Operations and Engineering roles before the end of the second quarter.\n\nWhat is working: referrals and the regional job fairs. What is not: the weekend postings.\n\nNext step: review the shortlist with department leads.",
     "updated": "2026-12-01"},
    {"heading": "Open Enrollment Reminder",
     "body": "Benefits choices close at the end of the month. Reminder emails go out every Monday until then.",
     "updated": "2026-11-18"},
]
json.dump({"rows": campaign}, open(f'{S}/campaign_summary.json', 'w'), indent=1)

def fish(id, type, title, stream, w, h, query, group='Charts', about='', label=None, **more):
    d = {"id": id, "type": type, "title": title, "label": label or title, "group": group, "stream": stream,
         "grid": {"w": w, "h": h}, "query": query}
    if about:
        d["description"] = about
    d.update(more)
    return d

count = {"agg": "count", "as": "n", "label": "People", "format": "number"}
active = [{"field": "status", "op": "=", "value": "Active"}]
cur = lambda f, a, l: {"agg": "sum", "as": a, "label": l, "format": "currency", "field": f}

people = [
    fish("h-bar", "bar", "Bar Chart", "hr_people", 6, 5,
         {"filters": active, "groupBy": "grade", "groupLabel": "Grade", "measures": [count]}, about="Active people by grade"),
    fish("h-pie", "pie", "Pie Chart", "hr_people", 6, 5,
         {"filters": active, "groupBy": "employment_type", "groupLabel": "Type", "measures": [count]}, about="Active people by employment type"),
    fish("h-line", "line", "Line Chart", "hr_people", 12, 4,
         {"filters": [{"field": "hire_date", "op": ">=", "value": "2023-01-01"}], "groupBy": "hire_date:quarter", "groupLabel": "Quarter",
          "measures": [{"agg": "count", "as": "n", "label": "Hires", "format": "number"}]}, about="Hires by quarter since 2023"),
    fish("h-area", "line", "Area Chart", "hr_people", 12, 4,
         {"filters": [{"field": "term_date", "op": ">=", "value": "2022-01-01"}], "groupBy": "term_date:quarter", "groupLabel": "Quarter",
          "measures": [{"agg": "count", "as": "n", "label": "Departures", "format": "number"}]}, about="Departures by quarter since 2022", area=True),
    fish("h-campaign", "text", "Campaign Summary", "campaign_summary", 6, 5,
         {"select": ["heading", "body", {"field": "updated", "format": "date"}], "pageSize": 5}, group="Text",
         about="Text read from a file; replace the file to update it"),
    fish("h-hr", "table", "HR", "hr_people", 6, 5,
         {"groupBy": "department", "groupLabel": "Department", "totals": True, "sort": {"by": "n", "dir": "desc"},
          "measures": [{"agg": "count", "as": "n", "label": "People", "format": "number"}]}, group="Ready-made",
         about="Headcount by department (a guess at what HR means)"),
    fish("h-gaps", "bar", "Coverage Gaps", "hr_people", 12, 5,
         {"filters": active, "groupBy": "location", "groupLabel": "Location", "seriesBy": "department", "measures": [count]}, group="Ready-made",
         about="Who is where, by department (a guess)", stack=True),
    fish("h-schedule", "table", "Schedule", "locations", 6, 4,
         {"select": ["location", "region", {"field": "lease_end", "format": "date"}], "sort": {"by": "lease_end", "dir": "asc"}, "pageSize": 10},
         group="Ready-made", about="Lease end dates (a guess at what Schedule means)"),
]
money = [
    fish("h-budget", "bar", "Budget", "budget_vs_actual", 6, 5,
         {"groupBy": "department", "groupLabel": "Department", "sort": {"by": "b", "dir": "desc"}, "measures": [cur("budget_amount", "b", "Budget")]},
         group="Ready-made", about="Budget by department (a guess)"),
    fish("h-spend", "line", "Spending by month", "actual", 12, 4,
         {"groupBy": "date:month", "groupLabel": "Month", "measures": [cur("amount", "a", "Spent")]}, group="Charts", about="Actual spending by month"),
]

def add(name, extra):
    p = f'{S}/aquarium_{name}.json'
    d = json.load(open(p))
    d["hatchery"] = people + extra
    json.dump(d, open(p, 'w'), indent=1)

add('workforce', [])
add('team', money[:1])
add('management', money)
print('ok')
