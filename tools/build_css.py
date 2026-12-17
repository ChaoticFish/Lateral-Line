#!/usr/bin/env python3
"""Minify a readable CSS file: properties sorted A-Z inside each rule.
:root, @media and @keyframes blocks stay in expanded multi-line form (house rule)."""
import re, sys

def parse_decls(body):
    out = []
    for d in re.split(r';(?![^()]*\))', body):
        d = d.strip()
        if d:
            k, v = d.split(':', 1)
            out.append((k.strip(), re.sub(r'\s+', ' ', v.strip())))
    return out

def minify_rule(sel, body):
    sel = re.sub(r'\s*,\s*', ',', re.sub(r'\s+', ' ', sel.strip()))
    sel = re.sub(r'\s*([>+~])\s*', r'\1', sel)
    decls = sorted(parse_decls(body), key=lambda kv: kv[0])
    return sel + '{' + ';'.join(f'{k}:{v}' for k, v in decls) + '}'

def expanded(sel, body, indent=''):
    decls = sorted(parse_decls(body), key=lambda kv: kv[0]) if not sel.startswith(':root') else parse_decls(body)
    return f'{indent}{sel.strip()} {{\n' + ''.join(f'{indent}  {k}: {v};\n' for k, v in decls) + f'{indent}}}\n'

def blocks(src):
    i, n = 0, len(src)
    while i < n:
        j = src.index('{', i)
        sel = src[i:j]
        depth, k = 1, j + 1
        while depth:
            c = src[k]
            depth += (c == '{') - (c == '}')
            k += 1
        yield sel.strip(), src[j + 1:k - 1]
        while k < n and src[k].isspace():
            k += 1
        i = k

def build(src):
    src = re.sub(r'/\*.*?\*/', '', src, flags=re.S)
    out = []
    for sel, body in blocks(src):
        if sel.startswith(':root') or sel.startswith('@keyframes'):
            out.append(expanded(sel, body))
        elif sel.startswith('@media'):
            inner = ''
            for s2, b2 in blocks(body):
                inner += expanded(s2, b2, '  ')
            out.append(sel + ' {\n' + inner + '}\n')
        else:
            out.append(minify_rule(sel, body))
    return ''.join(x if x.endswith('\n') else x for x in out)

if __name__ == '__main__':
    src = open(sys.argv[1]).read()
    open(sys.argv[2], 'w').write(build(src) + ('\n' if not build(src).endswith('\n') else ''))
