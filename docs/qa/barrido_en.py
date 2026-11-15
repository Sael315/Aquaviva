import json,re,sys,urllib.request
B='http://localhost:8765/?route=api/'
urls=['pronostico&region=mao','pronostico&id=5','nasa&region=mao','nasa&id=5','parcelas','mapa','reglas','calendario','prototipos','estado','fuentes']+[f'recomendacion&id={i}' for i in range(1,10)]+[f'series&id={i}' for i in (1,5)]+['recomendacion&id=5&escenario=crecida','recomendacion&id=2&escenario=lluvias','parcelas&escenario=crecida','calendario&id=5']
ES=re.compile(r'[áéíóúñ¿¡]|\b(el|la|los|las|de|del|que|con|para|por|sin|una|uno|es|en el|parcela|lluvia|riego|siembra|cultivo|agua|datos|semana|meses?)\b',re.I)
WHITE={'Mao','Esperanza','Laguna Salada','Jaibón','Amina','Boca de Mao','Valverde'}
seen={}
def walk(o,path,u):
    if isinstance(o,dict):
        for k,v in o.items(): walk(v,path+'.'+k,u)
    elif isinstance(o,list):
        for i,v in enumerate(o): walk(v,path+'[]',u)
    elif isinstance(o,str):
        s=o
        for w in WHITE: s=s.replace(w,'')
        if len(s)>3 and ES.search(s) and not re.match(r'^[a-z_0-9-]+$',o) and not o.startswith('http'):
            seen.setdefault(o,(u,path))
for u in urls:
    try:
        d=json.load(urllib.request.urlopen(B+u+'&lang=en',timeout=90))
    except Exception as e:
        print('ERR',u,e); continue
    walk(d,'',u)
for s,(u,p) in seen.items(): print(f'{u} {p}: {s[:160]}')
print(len(seen),'cadenas')
