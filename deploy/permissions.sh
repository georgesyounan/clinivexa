#!/usr/bin/env bash
set -euo pipefail

ROOT=/var/www/clinivexa
sudo usermod -aG www-data ubuntu
sudo chown -R ubuntu:www-data "$ROOT"
sudo find "$ROOT/public" -type d -exec chmod 755 {} \;
sudo find "$ROOT/public" -type f -exec chmod 644 {} \;
sudo find "$ROOT/app" -type d -exec chmod 750 {} \;
sudo find "$ROOT/app" -type f -exec chmod 640 {} \;
sudo chmod 2770 "$ROOT/app/storage" "$ROOT/app/uploads" "$ROOT/app/uploads/contracts" "$ROOT/app/uploads/patients"
sudo chmod 640 "$ROOT/app/config.local.php"
sudo find "$ROOT/database" "$ROOT/deploy" "$ROOT/tools" -type d -exec chmod 750 {} \;
sudo find "$ROOT/database" "$ROOT/deploy" "$ROOT/tools" -type f -exec chmod 640 {} \;
sudo chmod 750 "$ROOT/tools/create_super_admin.php" || true

echo "Clinivexa permissions applied."
