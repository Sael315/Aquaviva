@echo off
rem AquaViva - Puente MQTT -> Supabase (AR-001)
rem Doble clic para iniciarlo. Abre su propia ventana y se reinicia solo si se cae (espera 10 s).
rem Para detenerlo: cierra esta ventana (o Ctrl+C y responde S).
rem Necesita: Node 20+, "npm install" hecho una vez en esta carpeta y el archivo .env (no se sube a git).

title AquaViva - puente MQTT (AR-001)
chcp 65001 >nul
cd /d "%~dp0"

if not exist ".env" (
  echo [AquaViva] Falta el archivo .env en %~dp0
  echo Copia .env.example como .env y rellena los valores.
  pause
  exit /b 1
)
if not exist "node_modules\mqtt" (
  echo [AquaViva] Instalando dependencias por primera vez...
  call npm install
)

:bucle
echo.
echo [AquaViva] %date% %time%  Iniciando el puente. Cada lectura guardada muestra una linea con "AR-001".
node --env-file=.env puente.mjs
echo [AquaViva] %date% %time%  El puente se detuvo. Reinicio en 10 segundos (cierra la ventana para salir)...
timeout /t 10 /nobreak >nul
goto bucle
