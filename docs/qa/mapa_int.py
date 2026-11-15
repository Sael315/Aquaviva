from playwright.sync_api import sync_playwright
O='C:/AquaViva/docs/capturas/'
errs=[]
def shot(pg,n): pg.wait_for_timeout(700); pg.screenshot(path=O+n+'.png')
with sync_playwright() as p:
    b=p.chromium.launch()
    for w,h in [(1366,800),(375,812)]:
        pg=b.new_page(viewport={'width':w,'height':h})
        pg.on('pageerror',lambda e:errs.append(f'{w} {e}'))
        pg.on('console',lambda m:errs.append(f'{w} {m.text}') if m.type=='error' else None)
        pg.goto('http://localhost:8765/?route=mapa',wait_until='networkidle'); pg.wait_for_timeout(1200)
        pg.locator('.leaflet-marker-icon .m-pin').first.click(); shot(pg,f'int_mapa_pin_{w}')
        if w==375:
            pg.locator('.mp-ctl-btn').click(); shot(pg,f'int_mapa_capas_{w}'); pg.locator('.mp-ctl-btn').click()
            pg.locator('.mp-asa').click(); shot(pg,f'int_mapa_hojafull_{w}')
        pg.locator('#tab-lista').click(); shot(pg,f'int_mapa_lista_{w}')
        pg.locator('#tab-leyenda').click(); shot(pg,f'int_mapa_leyenda_{w}')
        if w==1366:
            pg.locator('.mp-ico[aria-label]').first.click(); pg.locator('.mp-ley-card > button').click(); shot(pg,f'int_mapa_plegado_{w}')
        pg.goto('http://localhost:8765/?route=mapa&escenario=crecida',wait_until='networkidle'); pg.wait_for_timeout(1200); shot(pg,f'int_mapa_crecida_{w}')
        pg.close()
    b.close()
print('\n'.join(errs) or 'sin errores')
