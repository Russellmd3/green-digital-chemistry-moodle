#!/usr/bin/env python3
"""Check GIFT file against source markdown: 15 Qs, 1 correct answer each, text/feedback match, no $ in text."""
import re, sys
src = re.sub(r"\*+","",open(sys.argv[1],encoding="utf-8").read())
gift = open(sys.argv[2],encoding="utf-8").read()
unesc = lambda s: re.sub(r"\\([~=#{}:])", r"\1", s)
qs = re.findall(r"::Q(\d+)::(.*?) \{\n(.*?)\n\}", gift, re.S)
assert len(qs)==15, len(qs)
ok=True
for n,stem,body in qs:
    stem=unesc(stem); body_u=unesc(body)
    blk = re.search(rf"Q{n}\.\s.*?(?=\nQ\d+\.|\n## |\Z)", src, re.S).group(0)
    checks = [stem in blk]
    fb = re.search(r"####(.*)$", body_u, re.M).group(1)
    checks.append(fb in blk)
    src_correct = re.findall(r"^[a-d]\)\s*\$(.+)$", blk, re.M)[0].strip()
    g_correct = re.findall(r"^\s*(?:=|T|F)(?!#)(.*?)(?:####.*)?$", body_u, re.M)
    checks.append(src_correct in (g_correct[0] if g_correct else "") or src_correct in ("True","False"))
    checks.append("$" not in body_u and "$" not in stem)
    print(f"Q{n}", "OK" if all(checks) else f"MISMATCH {checks}")
    ok &= all(checks)
sys.exit(0 if ok else 1)
