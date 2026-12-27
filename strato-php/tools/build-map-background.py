#!/usr/bin/env python3
"""Draws the background of /kaart from open government data and writes it to public_html/assets/map/.

Source: BRT TOP10NL, Kadaster via PDOK (CC BY 4.0, https://api.pdok.nl/brt/top10nl/ogc/v1). No key needed.
Run again only when the map is out of date:  pip install "shapely>=2" && python3 strato-php/tools/build-map-background.py
Downloads are kept in artifacts/map-source/; delete that folder to fetch new data.

base.svg shows the whole city; d-{column}-{row}.svg are 8 x 8 squares with streets and street names.
The projection must stay equal to happy_map_point() in app/map.php: 1 unit is 10 metres.
"""
import json
import math
import re
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from html import escape
from pathlib import Path

from shapely import transform
from shapely.geometry import box, shape
from shapely.ops import linemerge, unary_union

WEST, NORTH, WIDTH, HEIGHT, GRID = 5.06, 52.45, 2310, 1540, 8
ROOT = Path(__file__).resolve().parents[2]
CACHE = ROOT / "artifacts" / "map-source"
OUT = ROOT / "strato-php" / "public_html" / "assets" / "map"
BBOX = f"{WEST},{NORTH - HEIGHT / 11125},{WEST + WIDTH / 6795.6},{NORTH}"
COLLECTIONS = ["waterdeel_vlak", "terrein_vlak", "wegdeel_hartlijn", "spoorbaandeel_lijn", "plaats_vlak", "plaats_multivlak"]
DISTRICTS = {"Almere-Stad": "Almere Stad", "Almere-Haven": "Almere Haven", "Almere-Buiten": "Almere Buiten",
             "Almere-Poort": "Almere Poort", "Almere-Hout": "Almere Hout", "Oosterwold": "Oosterwold"}
STYLE = ("<style>.w{fill:#b5d6e2}.b{fill:#e9e4d6}.f{fill:#c3dcb8}.s{fill:#f0dfae}path{stroke-linejoin:round;stroke-linecap:round}"
         ".l{fill:none;stroke:#fff}.m{fill:none;stroke:#f3cf7a}.h{fill:none;stroke:#e0a24c}.p{fill:none;stroke:#b9ab8d}"
         ".r{fill:none;stroke:#7d8a86}text{font-family:system-ui,sans-serif;fill:#3c4f48;text-anchor:middle;paint-order:stroke;"
         "stroke:#fbfaf5;stroke-linejoin:round}</style>")


def fetch(name):
    target = CACHE / f"{name}.json"
    if not target.exists():
        url = f"https://api.pdok.nl/brt/top10nl/ogc/v1/collections/{name}/items?f=json&limit=1000&bbox={BBOX}"
        features = []
        while url:
            page = json.load(urllib.request.urlopen(url, timeout=60))
            features += page["features"]
            url = next((link["href"] for link in page["links"] if link["rel"] == "next"), None)
        target.write_text(json.dumps(features))
    project = lambda c: (c - [WEST, NORTH]) * [6795.6, -11125]
    return [(f["properties"], transform(shape(f["geometry"]), project).buffer(0) if "vlak" in name
             else transform(shape(f["geometry"]), project)) for f in json.loads(target.read_text())]


def parts(geometry):
    return [p for g in getattr(geometry, "geoms", [geometry]) for p in (parts(g) if hasattr(g, "geoms") else [g]) if not p.is_empty]


def number(value, digits):
    return f"{value:.{digits}f}".rstrip("0").rstrip(".") if digits else str(round(value))


def path(geometry, css, digits, stroke=None):
    commands = []
    for part in parts(geometry):
        rings = [part.exterior, *part.interiors] if part.geom_type == "Polygon" else [part] if part.geom_type == "LineString" else []
        for ring in rings:
            points = []
            for x, y in ring.coords:
                point = f"{number(x, digits)} {number(y, digits)}"
                if not points or points[-1] != point:
                    points.append(point)
            if len(points) > (2 if part.geom_type == "Polygon" else 1):
                commands.append("M" + "L".join(points) + ("z" if part.geom_type == "Polygon" else ""))
    if not commands:
        return ""
    width = f' stroke-width="{stroke}"' if stroke else ' fill-rule="evenodd"'
    return f'<path class="{css}"{width} d="{"".join(commands)}"/>'


def big(geometry, area):
    return unary_union([p for p in parts(geometry) if p.area >= area])


def text(label, x, y, size, turn=0):
    rotate = f' transform="rotate({number(turn, 0)} {number(x, 1)} {number(y, 1)})"' if turn else ""
    return f'<text x="{number(x, 1)}" y="{number(y, 1)}" font-size="{size}" stroke-width="{round(size / 5, 2)}"{rotate}>{escape(label)}</text>'


def street_names(roads, area):
    """One name per street and square, on its longest piece and turned along the street."""
    by_name = {}
    for p, g in roads:
        if p["naam"] and p["typeweg"] != "autosnelweg":
            by_name.setdefault(p["naam"].split("|")[0], []).append(g)
    labels, used = [], []
    for name, lines in sorted(by_name.items(), key=lambda item: -sum(l.length for l in item[1])):
        merged = unary_union(lines).intersection(area)
        merged = linemerge(merged) if merged.geom_type == "MultiLineString" else merged
        pieces = [p for p in parts(merged) if p.geom_type == "LineString"]
        size = 2.1
        length = len(name) * size * 0.55
        if not pieces or max(p.length for p in pieces) < length:
            continue
        line = max(pieces, key=lambda p: p.length)
        start, end = (line.interpolate(line.length / 2 + side * length / 2) for side in (-1, 1))
        middle = line.interpolate(line.length / 2)
        turn = math.degrees(math.atan2(end.y - start.y, end.x - start.x))
        turn = turn - 180 if turn > 90 else turn + 180 if turn < -90 else turn
        half = length / 2 + 0.6
        corners = box(-half, -1.3, half, 1.3)
        c, s = math.cos(math.radians(turn)), math.sin(math.radians(turn))
        place = transform(corners, lambda p: p @ [[c, s], [-s, c]] + [middle.x, middle.y])
        # Skip a name that would cross another one or be cut off at the edge of the square.
        if not area.contains(place) or any(place.intersects(other) for other in used):
            continue
        used.append(place)
        # The baseline sits a third of the letter height below the middle of the street.
        labels.append(text(name, middle.x - s * 0.7, middle.y + c * 0.7, size, turn))
    return "".join(labels)


def write(name, view, body):
    x, y, w, h = view
    svg = (f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="{x:g} {y:g} {w:g} {h:g}" width="{w * 4:g}" height="{h * 4:g}">{STYLE}'
           f'<rect x="{x:g}" y="{y:g}" width="{w:g}" height="{h:g}" fill="#f4f1e6"/>{body}</svg>\n')
    (OUT / name).write_text(re.sub(r"\n+$", "\n", svg), encoding="utf-8")


def main():
    CACHE.mkdir(parents=True, exist_ok=True)
    OUT.mkdir(parents=True, exist_ok=True)
    with ThreadPoolExecutor(4) as pool:
        water, land, roads, rail, *places = pool.map(fetch, COLLECTIONS)
    places = places[0] + places[1]
    page = box(0, 0, WIDTH, HEIGHT)
    layers = {
        "b": unary_union([g for p, g in places if p["typegebied"] in ("woonkern", "industriekern", "deelkern")]),
        "f": unary_union([g for p, g in land if p["typelandgebruik"].startswith(("bos", "populieren"))]),
        "s": unary_union([g for p, g in land if p["typelandgebruik"] == "zand"]),
        "w": unary_union([g for p, g in water]),
    }
    layers = {css: g.intersection(page) for css, g in layers.items()}
    roads = [(p, g.intersection(page)) for p, g in roads if p["status"] == "in gebruik" and p["typeweg"] != "veerverbinding"]
    rail = unary_union([g for _, g in rail]).intersection(page)

    def kind(*types):
        return unary_union([g for p, g in roads if p["typeweg"] in types])

    paths = unary_union([g for p, g in roads if p["typeweg"] == "overig"])
    network = [("p", paths, 0.25), ("l", kind("straat"), 0.9), ("l", kind("lokale weg"), 1.4),
               ("m", kind("regionale weg"), 1.8), ("h", kind("autosnelweg", "hoofdweg"), 2.4), ("r", rail, 0.6)]
    network = [(css, linemerge(g) if g.geom_type == "MultiLineString" else g, width) for css, g, width in network]

    body = "".join(path(big(layers[css], 12 if css == "w" else 25).simplify(0.8), css, 0) for css in "bfsw")
    for (css, g, _), width in zip(network[2:], (2, 3.5, 6, 2)):
        body += path(g.simplify(0.8), css, 0, width)
    # Largest first: some names are used for a small neighbourhood as well.
    for p, g in sorted(places, key=lambda place: -place[1].area):
        if p["naamnl"] in DISTRICTS and page.contains(g.representative_point()) and g.area > 1000:
            spot = g.centroid if g.contains(g.centroid) else g.representative_point()
            body += text(DISTRICTS.pop(p["naamnl"]), spot.x, spot.y, 38)
    write("base.svg", (0, 0, WIDTH, HEIGHT), body)

    w, h = WIDTH / GRID, HEIGHT / GRID
    for column in range(GRID):
        for row in range(GRID):
            # A little overlap keeps thick lines whole at the edge.
            area = box(column * w, row * h, (column + 1) * w, (row + 1) * h)
            wide = area.buffer(3)
            body = "".join(path(layers[css].intersection(wide).simplify(0.15), css, 1) for css in "bfsw")
            for css, g, width in network:
                body += path(g.intersection(wide).simplify(0.15), css, 1, width)
            near = [(p, g) for p, g in roads if g.intersects(area)]
            # 0.3 units (3 metres) of overlap hides the seam between two squares; see happy_map_images().
            write(f"d-{column}-{row}.svg", (column * w - 0.3, row * h - 0.3, w + 0.6, h + 0.6), body + street_names(near, area))
    print(f"{len(list(OUT.glob('*.svg')))} files, {sum(f.stat().st_size for f in OUT.glob('*.svg')) // 1024} KB; districts without label: {list(DISTRICTS.values())}")


if __name__ == "__main__":
    main()
