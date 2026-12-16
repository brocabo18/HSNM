@echo off
REM Set RAILWAY_PGPASSWORD, RAILWAY_HOST, RAILWAY_PORT, RAILWAY_USER, RAILWAY_DB in your environment before running.
if "%RAILWAY_PGPASSWORD%"=="" (
    echo ERROR: RAILWAY_PGPASSWORD environment variable is not set.
    exit /b 1
)
set PGPASSWORD=%RAILWAY_PGPASSWORD%
set PSQL="C:\Program Files\PostgreSQL\18\bin\psql.exe"
if "%RAILWAY_HOST%"=="" set RAILWAY_HOST=localhost
if "%RAILWAY_PORT%"=="" set RAILWAY_PORT=5432
if "%RAILWAY_USER%"=="" set RAILWAY_USER=postgres
if "%RAILWAY_DB%"=="" set RAILWAY_DB=railway

echo Testing connection...
%PSQL% -h %RAILWAY_HOST% -p %RAILWAY_PORT% -U %RAILWAY_USER% -d %RAILWAY_DB% -c "SELECT COUNT(*) FROM users;"
echo.
echo Importing data...
%PSQL% -h %RAILWAY_HOST% -p %RAILWAY_PORT% -U %RAILWAY_USER% -d %RAILWAY_DB% -f "%~dp0schema_export.sql"
echo.
echo Done! Verifying...
%PSQL% -h %RAILWAY_HOST% -p %RAILWAY_PORT% -U %RAILWAY_USER% -d %RAILWAY_DB% -c "SELECT table_name, (SELECT COUNT(*) FROM information_schema.columns WHERE table_name=t.table_name) as cols FROM information_schema.tables t WHERE table_schema='public' ORDER BY table_name;"
