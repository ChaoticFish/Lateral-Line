#!/usr/bin/env python3
"""Lateral Line spike: build media/css/ll.min.css from src-css/ll.css.

House rules: minified, properties sorted A-Z inside every rule. :root, @media and
@keyframes blocks stay in expanded multi-line form (properties still sorted, except
inside @keyframes where only the order of the steps matters).

Run from the package folder:  python3 build.py
"""
import re
import sys
from pathlib import Path

HERE = Path(__file__).resolve().parent
SRC = HERE / "src-css" / "ll.css"
OUT = HERE / "media" / "css" / "ll.min.css"


def strip_comments(css):
    return re.sub(r"/\*.*?\*/", "", css, flags=re.S)


def split_blocks(css):
    """Yield (prelude, body) for each top-level block."""
    i, n = 0, len(css)
    while i < n:
        j = css.find("{", i)
        if j == -1:
            break
        prelude = css[i:j].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            if css[k] == "{":
                depth += 1
            elif css[k] == "}":
                depth -= 1
            k += 1
        yield prelude, css[j + 1:k - 1]
        i = k


def decls(body):
    items = []
    for part in body.split(";"):
        part = part.strip()
        if not part:
            continue
        name, _, val = part.partition(":")
        name = name.strip()
        val = re.sub(r"\s+", " ", val.strip())
        val = re.sub(r"\s*,\s*", ",", val)
        val = re.sub(r"\s*([()])\s*", r"\1", val) if False else val
        items.append((name, val))
    return items


def sel(s):
    s = re.sub(r"\s+", " ", s.strip())
    return re.sub(r"\s*,\s*", ",", s)


def rule_min(prelude, body, sort=True):
    d = decls(body)
    if sort:
        d = sorted(d, key=lambda x: x[0])
    return sel(prelude) + "{" + ";".join(f"{n}:{v}" for n, v in d) + "}"


def rule_expanded(prelude, body, indent, sort=True):
    d = decls(body)
    if sort:
        d = sorted(d, key=lambda x: x[0])
    pad = " " * indent
    lines = [f"{pad}{sel(prelude).replace(',', ', ')} {{"]
    lines += [f"{pad}  {n}: {v};" for n, v in d]
    lines.append(f"{pad}}}")
    return "\n".join(lines)


def main():
    css = strip_comments(SRC.read_text(encoding="utf-8"))
    out = []
    for prelude, body in split_blocks(css):
        if prelude.startswith("@media") or prelude.startswith("@keyframes"):
            keyframes = prelude.startswith("@keyframes")
            inner = [rule_expanded(p, b, 2, sort=not keyframes) for p, b in split_blocks(body)]
            out.append(prelude + " {\n" + "\n".join(inner) + "\n}")
        elif prelude == ":root":
            out.append(rule_expanded(prelude, body, 0))
        else:
            out.append(rule_min(prelude, body))
    text = "\n".join(out) + "\n"
    OUT.parent.mkdir(parents=True, exist_ok=True)
    OUT.write_text(text, encoding="utf-8")
    print(f"wrote {OUT.relative_to(HERE)} ({len(text)} bytes)")
    return 0


if __name__ == "__main__":
    sys.exit(main())
