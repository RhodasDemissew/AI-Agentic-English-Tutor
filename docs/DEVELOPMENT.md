# Local development

## Requirements

Docker Desktop with Linux containers, Git and Python 3.

## Set up

```powershell
powershell -ExecutionPolicy Bypass -File dev/setup.ps1
docker compose up -d
```

Open http://localhost:8088. The stack uses Moodle 4.4.2, PHP 8.2 and MariaDB 10.11. The web port is bound to localhost only, and the database port is not published. The accounts and passwords created by the scripts in `dev/` are for this local site only.

`docker compose stop` keeps your data.

## Run the checks

The scripts create fictional data and only run on the local site. Keep cron running.

```powershell
python dev/sample_pdf.py
docker compose exec -T --user www-data web php /opt/aiel-dev/smoke.php
docker compose exec -T --user www-data web php /opt/aiel-dev/prepare_student_fixture.php
docker compose cp web:/var/moodledata/aiel-test.json .local/aiel-test.json
python dev/student_checks.py .local/aiel-test.json
docker compose exec -T --user www-data web php /opt/aiel-dev/post_checks.php
docker compose exec -T --user www-data web php /opt/aiel-dev/final_checks.php
docker compose exec -T --user www-data web php /opt/aiel-dev/quiz_settings_checks.php
```

The editing and publishing checks need a fresh fixture:

```powershell
docker compose exec -T --user www-data web php /opt/aiel-dev/smoke.php
docker compose cp web:/var/moodledata/aiel-test.json .local/aiel-test.json
python dev/http_checks.py .local/aiel-test.json
docker compose exec -T --user www-data web php admin/cli/check_database_schema.php
```

PHPUnit tests are in `aienglishlesson/tests`.

## Build

```powershell
powershell -File dev/package.ps1
python dev/build_js.py
```

The first command builds the installable ZIP in `dist/`. Run the second one after changing the recorder's JavaScript source.
