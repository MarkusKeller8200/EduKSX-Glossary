"""Bewertet einen ZAP-JSON-Bericht (#532): scheitert bei Befunden ab «Mittel», die nicht in regeln.tsv ignoriert sind.

Aufruf: python3 .zap/bewerten.py bericht.json regeln.tsv  (Ausgabe als Markdown für die Zusammenfassung)
"""

import json
import sys

STUFEN = {"0": "Info", "1": "Niedrig", "2": "Mittel", "3": "Hoch"}


def main() -> int:
    bericht, regeln = sys.argv[1], sys.argv[2]
    ignoriert = set()
    with open(regeln, encoding="utf-8") as f:
        for zeile in f:
            if zeile.startswith("#") or not zeile.strip():
                continue
            teile = zeile.rstrip("\n").split("\t")
            if len(teile) >= 2 and teile[1].strip().upper() == "IGNORE":
                ignoriert.add(teile[0].strip())

    with open(bericht, encoding="utf-8") as f:
        daten = json.load(f)

    zeilen, kritisch = [], 0
    for site in daten.get("site", []):
        for alert in site.get("alerts", []):
            rid, risk = str(alert.get("pluginid")), str(alert.get("riskcode"))
            status = "ignoriert" if rid in ignoriert else ("**Fehler**" if int(risk) >= 2 else "Hinweis")
            if status == "**Fehler**":
                kritisch += 1
            zeilen.append((-int(risk), rid, alert.get("name", ""), STUFEN.get(risk, risk), alert.get("count", ""), status))

    print("## ZAP-Scan\n")
    print("| Stufe | Regel | Befund | Anzahl | Bewertung |\n| --- | --- | --- | --- | --- |")
    for _, rid, name, stufe, anzahl, status in sorted(zeilen):
        print(f"| {stufe} | {rid} | {name} | {anzahl} | {status} |")
    if not zeilen:
        print("| – | – | keine Befunde | – | – |")
    print(f"\n{kritisch} Befund(e) ab «Mittel» ohne Ausnahme.")
    return 1 if kritisch else 0


if __name__ == "__main__":
    sys.exit(main())
