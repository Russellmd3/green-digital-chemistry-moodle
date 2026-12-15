#!/usr/bin/env python3
"""Generate users.csv for Moodle upload: 1 manager, 2 teachers, 10 students (invented names, no real data).
Set initial passwords yourself via Moodle's 'force password change' (password column below is a placeholder to replace)."""
import csv
names=["Arta Krasniqi","Dren Berisha","Elira Gashi","Faton Morina","Gentiana Hoxha","Hana Shala","Ilir Rama","Jeta Kelmendi","Kreshnik Dibra","Lule Mehmeti"]
rows=[("manager1","Mira","Admin","manager"),("teacher1","Teo","Lecturer","editingteacher"),("teacher2","Tara","Assistant","editingteacher")]
rows+=[(f"student{i+1}",n.split()[0],n.split()[1],"student") for i,n in enumerate(names)]
with open("users.csv","w",newline="") as f:
    w=csv.writer(f); w.writerow(["username","password","firstname","lastname","email","course1","role1","group1"])
    for i,(u,fn,ln,r) in enumerate(rows):
        grp = ("Blended" if i%2 else "MOOC") if r=="student" else ""
        w.writerow([u,"CHANGE_ME_Temp1!",fn,ln,f"{u}@example.invalid","GDTD-501",r,grp])
