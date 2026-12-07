"""Vérifie les positions des textes réellement écrits dans le PDF (Poppler)."""
import pathlib
import subprocess
import sys
import xml.etree.ElementTree as ET

MM = 72 / 25.4
NS = {"x": "http://www.w3.org/1999/xhtml"}


def centre(line):
    return (float(line.attrib["yMin"]) + float(line.attrib["yMax"])) / 2


def verifier(path):
    xml = subprocess.check_output(["pdftotext", "-bbox-layout", str(path), "-"])
    pages = ET.fromstring(xml).findall(".//x:page", NS)
    assert len(pages) == 1, f"{path}: pagination"
    page = pages[0]
    hauteur, largeur = float(page.attrib["height"]), float(page.attrib["width"])
    assert abs(hauteur - 297 * MM) < 1 and abs(largeur - 210 * MM) < 1
    lignes = []
    for line in page.findall(".//x:line", NS):
        texte = " ".join(word.text or "" for word in line.findall("x:word", NS))
        lignes.append((texte, line))
    coupes = [line for texte, line in lignes if "Couper ici" in texte]
    assert len(coupes) == 1, f"{path}: découpe absente ou dupliquée"
    coupe = centre(coupes[0])
    assert abs(coupe - hauteur / 2) <= 2 * MM, f"{path}: découpe à {coupe / MM:.1f} mm"
    titres = sorted(centre(line) for texte, line in lignes if "REÇU DE PAIEMENT" in texte.upper())
    assert len(titres) == 2 and titres[0] < 25 * MM and hauteur / 2 < titres[1] < (148.5 + 25) * MM
    fin = max(float(line.attrib["yMax"]) for _, line in lignes)
    assert 3 * MM <= hauteur - fin <= 8 * MM, f"{path}: marge basse {(hauteur-fin)/MM:.1f} mm"
    print(f"{path.name}: coupe {coupe/MM:.1f} mm ; marge basse {(hauteur-fin)/MM:.1f} mm")


if __name__ == "__main__":
    dossier = pathlib.Path(sys.argv[1])
    pdfs = sorted(dossier.glob("*.pdf"))
    attendus = {f"{modele}-{cas}.pdf" for modele in ("classic", "modern") for cas in ("court", "normal", "charge", "grand")}
    assert attendus <= {pdf.name for pdf in pdfs}, "reçus de recette manquants"
    for pdf in pdfs:
        verifier(pdf)
