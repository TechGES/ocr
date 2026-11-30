#!/usr/bin/env python3
"""
ID-3314 : génère les documents de test SYNTHÉTIQUES de tests/Fixtures/documents.

Aucune donnée réelle : tous les noms, numéros et adresses sont fictifs
(préfixes TEST/SPECIMEN, SIREN en 000 000 0xx, code postal 00000 pour l'acte).
Chaque page porte le filigrane « SPÉCIMEN - DONNÉES FICTIVES ».
Sortie déterministe (octets identiques à chaque exécution) : le SHA-256 est
consigné dans tests/Fixtures/manifest.json.

Usage : python3 tests/Support/generate_synthetic_fixtures.py
Dépendances (développement uniquement, pas nécessaires pour la CI) : pillow, reportlab,
et les polices DejaVu aux chemins Linux ci-dessous (paquet fonts-dejavu-core).
La sortie de référence (SHA-256 du manifeste) a été produite sous Linux :
lancer le script dans un conteneur Debian/Ubuntu plutôt que sur macOS.
"""
import io
import sys
from pathlib import Path

from PIL import Image, ImageDraw, ImageFont
from reportlab.lib.pagesizes import A4
from reportlab.lib.utils import ImageReader
from reportlab.pdfgen import canvas

OUT = Path(__file__).resolve().parents[1] / "Fixtures" / "documents"
FONT = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
FONT_B = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"
WATERMARK = "SPÉCIMEN - DONNÉES FICTIVES"


def font(size, bold=False):
    return ImageFont.truetype(FONT_B if bold else FONT, size)


def card_image(title, lines, size=(1000, 640), tint=(236, 240, 247)):
    img = Image.new("RGB", size, tint)
    d = ImageDraw.Draw(img)
    d.rectangle([12, 12, size[0] - 12, size[1] - 12], outline=(40, 60, 110), width=4)
    d.text((40, 30), title, font=font(26, True), fill=(40, 60, 110))
    y = 110
    for label, value in lines:
        d.text((40, y), label.upper(), font=font(18), fill=(90, 90, 90))
        d.text((40, y + 22), value, font=font(30, True), fill=(10, 10, 10))
        y += 78
    # filigrane
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    ld = ImageDraw.Draw(layer)
    ld.text((60, size[1] - 150), WATERMARK, font=font(44, True), fill=(200, 0, 0, 90))
    layer = layer.rotate(8, resample=Image.BICUBIC)
    img.paste(layer, (0, 0), layer)
    return img


def page_image(title, lines, size=(1240, 1754)):
    """Page A4 « scannée » (image seule, aucun texte extractible)."""
    img = Image.new("RGB", size, (252, 252, 250))
    d = ImageDraw.Draw(img)
    d.text((80, 80), title, font=font(44, True), fill=(20, 20, 20))
    y = 220
    for line in lines:
        d.text((80, y), line, font=font(30), fill=(20, 20, 20))
        y += 58
    layer = Image.new("RGBA", size, (0, 0, 0, 0))
    ImageDraw.Draw(layer).text((100, size[1] // 2 + 200), WATERMARK, font=font(58, True), fill=(200, 0, 0, 80))
    layer = layer.rotate(15, resample=Image.BICUBIC)
    img.paste(layer, (0, 0), layer)
    return img


def save_pdf_images(path, images):
    c = canvas.Canvas(str(path), pagesize=A4, invariant=1, pageCompression=1)
    c.setTitle("Spécimen fictif")
    c.setAuthor("TechGES test fixtures generator")
    for img in images:
        buf = io.BytesIO()
        img.save(buf, "PNG")
        buf.seek(0)
        c.drawImage(ImageReader(buf), 0, 0, width=A4[0], height=A4[1])
        c.showPage()
    c.save()


def save_pdf_text(path, pages):
    c = canvas.Canvas(str(path), pagesize=A4, invariant=1, pageCompression=1)
    c.setTitle("Spécimen fictif")
    c.setAuthor("TechGES test fixtures generator")
    for title, lines in pages:
        c.setFont("Helvetica-Bold", 16)
        c.drawString(56, 790, title)
        c.setFont("Helvetica", 11)
        y = 750
        for line in lines:
            c.drawString(56, y, line)
            y -= 18
        c.saveState()
        c.setFillColorRGB(0.8, 0, 0, alpha=0.25)
        c.setFont("Helvetica-Bold", 40)
        c.translate(120, 300)
        c.rotate(30)
        c.drawString(0, 0, WATERMARK)
        c.restoreState()
        c.showPage()
    c.save()


def require_fonts():
    missing = [p for p in (FONT, FONT_B) if not Path(p).is_file()]
    if missing:
        sys.exit(
            "Police(s) introuvable(s) : " + ", ".join(missing) + "\n"
            "Le générateur attend les polices DejaVu aux chemins Linux (paquet fonts-dejavu-core).\n"
            "Lancer le script dans un conteneur Debian/Ubuntu ; une autre police changerait les SHA-256 du manifeste."
        )


def main():
    require_fonts()
    for sub in ("cin", "kbis", "acte_propriete"):
        (OUT / sub).mkdir(parents=True, exist_ok=True)

    # --- CIN / titre de séjour (images)
    card_image("CARTE NATIONALE D'IDENTITÉ (SPÉCIMEN)", [
        ("Nom", "EXEMPLE"), ("Prénoms", "Camille-Alix, Marie"),
        ("Date de naissance", "01.01.1990"), ("N° du document", "TEST00001"),
    ]).save(OUT / "cin/cin_synthetic.webp", "WEBP", quality=80, method=4)
    card_image("CARTE NATIONALE D'IDENTITÉ ÉLECTRONIQUE (SPÉCIMEN)", [
        ("Nom", "EXEMPLE"), ("Prénoms", "Dominique-Sacha, Jean"),
        ("Date de naissance", "03.02.1985"), ("N° du document", "TEST00002"),
        ("Adresse", "1 RUE DE L'EXEMPLE 33000 BORDEAUX"),
    ]).save(OUT / "cin/cnie_synthetic.jpg", "JPEG", quality=85, optimize=False, progressive=False)

    # --- CIN / titre de séjour (PDF « scan » : image seule)
    save_pdf_images(OUT / "cin/cin_scan_synthetic.pdf", [
        page_image("CARTE NATIONALE D'IDENTITÉ (SPÉCIMEN)", [
            "Nom : SPECIMEN", "Prénoms : Claude Test",
            "Né(e) le 06.05.1970", "N° du document : TEST00003",
            "Adresse : 2 AVENUE FICTIVE 31000 TOULOUSE",
        ])])
    save_pdf_images(OUT / "cin/titre_sejour_synthetic.pdf", [
        page_image("TITRE DE SÉJOUR (SPÉCIMEN)", [
            "Nom : FICTIF", "Prénom : Sam",
            "Né(e) le 08.07.1980", "N° du document : TEST00004",
            "Nationalité : MAR",
            "Adresse : 3 PLACE DE L'EXEMPLE 13001 MARSEILLE",
        ])])

    # --- KBIS
    save_pdf_text(OUT / "kbis/kbis_text_synthetic_a.pdf", [
        ("EXTRAIT KBIS (SPÉCIMEN) - DONNÉES FICTIVES", [
            "Immatriculation au RCS : 000 000 018 R.C.S. Paris",
            "Date d'immatriculation : 01/01/2000",
            "Dénomination : SOCIETE EXEMPLE SPECIMEN",
            "Forme juridique : Société par actions simplifiée",
            "Adresse du siège : 1 RUE DE L'EXEMPLE 75001 Paris",
            "Gérance / Direction :",
            "Président : Alex SPECIMEN",
            "Commissaire aux comptes titulaire : CABINET EXEMPLE AUDIT",
        ])])
    save_pdf_text(OUT / "kbis/kbis_text_synthetic_b.pdf", [
        ("EXTRAIT KBIS (SPÉCIMEN) - DONNÉES FICTIVES", [
            "Immatriculation au RCS : 000 000 026 R.C.S. Lyon",
            "Date d'immatriculation : 03/02/2010",
            "Dénomination : ENERGIE FICTIVE SERVICE",
            "Forme juridique : Société anonyme",
            "Adresse du siège : 5 COURS DE L'EXEMPLE 69001 Lyon",
            "Président : HOLDING FICTIVE",
        ]),
        ("EXTRAIT KBIS (SPÉCIMEN) - suite", [
            "Directeur général : Jean EXEMPLE",
            "Observations : document synthétique de test, sans valeur légale.",
        ])])
    save_pdf_images(OUT / "kbis/kbis_scan_synthetic.pdf", [
        page_image("EXTRAIT KBIS (SPÉCIMEN)", [
            "Immatriculation au RCS : 000 000 034 R.C.S. Paris",
            "Date d'immatriculation : 02/01/2015",
            "Dénomination : ATELIER FICTIF",
            "Adresse du siège : 8 RUE DE L'EXEMPLE 75008 Paris",
            "Gérant : ALEX TEST",
        ])])

    # --- Acte de propriété
    card_image("ACTE DE VENTE (SPÉCIMEN)", [
        ("Vendeurs", "Alex EXEMPLE, Sam SPECIMEN"),
        ("Parcelle", "Section I n° 33"),
        ("Parcelle", "Section I n° 68"),
        ("Parcelle", "Section I n° 641"),
    ]).save(OUT / "acte_propriete/acte_synthetic.jpg", "JPEG", quality=85)
    pages = [("TITRE DE PROPRIÉTÉ (SPÉCIMEN) - page %d/3" % i, [
        "Désignation du bien : terrain situé à VILLE-EXEMPLE (00000)",
        "Adresse : 12 RUE DE L'EXEMPLE",
        "Cadastre : section ZX numéro 12, lieudit « LE CLOS FICTIF »",
        "Propriétaire : SCI EXEMPLE FICTIVE",
        "Page de remplissage %d : document synthétique, sans valeur légale." % i,
    ]) for i in (1, 2, 3)]
    save_pdf_text(OUT / "acte_propriete/titre_propriete_synthetic.pdf", pages)


if __name__ == "__main__":
    main()
