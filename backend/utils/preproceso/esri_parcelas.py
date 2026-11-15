"""Mosaico Esri World Imagery con los polígonos de las parcelas (verificación visual)."""
import io, requests
from PIL import Image, ImageDraw
from shapely.geometry import shape
import comun
pars = comun.parcelas()
ims = []
for p in pars:
    g = shape(p["geojson"]); x0, y0, x1, y1 = g.bounds
    mx, my = 300 / 111320 / 0.9406, 300 / 110574  # ~300 m a 19.6 N
    b = (x0 - mx, y0 - my, x1 + mx, y1 + my)
    # misma escala en x e y: ajustar a cuadrado
    w, h = (b[2] - b[0]) * 0.9406, b[3] - b[1]; s = max(w, h)
    cx, cy = (b[0] + b[2]) / 2, (b[1] + b[3]) / 2
    b = (cx - s / 2 / 0.9406, cy - s / 2, cx + s / 2 / 0.9406, cy + s / 2)
    r = requests.get("https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/export",
                     params={"bbox": ",".join(map(str, b)), "bboxSR": 4326, "imageSR": 4326, "size": "500,500", "format": "png", "f": "image"}, headers=comun.UA, timeout=60)
    im = Image.open(io.BytesIO(r.content)).convert("RGB"); d = ImageDraw.Draw(im)
    geoms = [g] if g.geom_type == "Polygon" else list(g.geoms)
    for q in geoms:
        pts = [((x - b[0]) / (b[2] - b[0]) * 500, (b[3] - y) / (b[3] - b[1]) * 500) for x, y in q.exterior.coords]
        d.line(pts, fill=(255, 0, 0), width=2)
    d.text((6, 6), f"P{p['id']} {p['cultivo_actual']}  {s*111320/1000*1000:.0f} m", fill=(255, 255, 0))
    im.save(comun.CACHE / f"esri_p{p['id']}.png"); ims.append(im)
m = Image.new("RGB", (1500, 1500))
for i, im in enumerate(ims): m.paste(im, ((i % 3) * 500, (i // 3) * 500))
m.save(comun.CACHE / "esri_parcelas_mosaico.png"); print(len(ims), [(p['id'], p['nombre'], p['cultivo_actual']) for p in pars])
