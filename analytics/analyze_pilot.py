#!/usr/bin/env python3
"""Pilot analysis. Inputs (anonymised CSV exports, see README in this folder):
  quiz_attempts.csv : student_id, group, question, correct (0/1)
  completion.csv    : student_id, group, phase (1-7 last completed 5E section), minutes_on_module
Outputs: flagged questions (<30% or >95% correct), most common stopping phase, mean time vs planned 2-3 h."""
import sys, pandas as pd
q = pd.read_csv(sys.argv[1]); c = pd.read_csv(sys.argv[2])
rate = q.groupby("question")["correct"].mean().round(3)
print("Correct-answer rate per question:\n", rate.to_string(), "\n")
flag = rate[(rate < 0.30) | (rate > 0.95)]
print("FLAGGED (<30% or >95%):\n", flag.to_string() if len(flag) else "none", "\n")
stop = c[c["phase"] < 7]["phase"].value_counts()
print("Phase where students stopped (counts):\n", stop.to_string() if len(stop) else "all finished", "\n")
for g, d in c.groupby("group"):
    m = d["minutes_on_module"].mean()
    print(f"{g}: mean {m:.0f} min ({m/60:.1f} h) vs planned 120-180 min -> {'within' if 120<=m<=180 else 'outside'} plan")
