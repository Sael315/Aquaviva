"""Proporción 60-30-10 aproximada por captura: azul (#113348/#024B75 y oscuros azulados), arena (cremas claros), acento (resto)."""
import sys,glob
from PIL import Image
def cls(r,g,b):
    if b>=r and r<90 and g<110: return 'azul'
    if r>200 and g>190 and b>160 and r>=b: return 'arena'
    if r>235 and g>235 and b>235: return 'arena'
    return 'acento'
for v in ['landing','panel','mapa','ficha','calendario','rotacion','prototipos','fuentes','sobre']:
    im=Image.open(f'C:/AquaViva/docs/capturas/{v}_1366.png').convert('RGB'); im.thumbnail((400,4000))
    c={'azul':0,'arena':0,'acento':0}
    for px in im.getdata(): c[cls(*px)]+=1
    t=sum(c.values()); print(f"{v:11s} azul {100*c['azul']/t:4.0f}%  arena {100*c['arena']/t:4.0f}%  acento {100*c['acento']/t:4.0f}%")
