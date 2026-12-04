#!/usr/bin/env bash
set -euo pipefail

APP_DIR="/var/www/clinivexa"

if [[ "${EUID}" -ne 0 ]]; then
  echo "Run this installer with sudo:"
  echo "  sudo bash ${APP_DIR}/deploy/install-email-automation.sh"
  exit 1
fi

if [[ ! -f "${APP_DIR}/tools/install_email_queue.php" ]]; then
  echo "Clinivexa email update files were not found in ${APP_DIR}."
  exit 1
fi

install -d -o www-data -g www-data -m 0775 "${APP_DIR}/app/storage"

# Install/upgrade the queue table using Clinivexa's private database credentials.
sudo -u www-data /usr/bin/php "${APP_DIR}/tools/install_email_queue.php"

# Retry queued transactional email every minute. Failed sends use exponential backoff,
# so Postmark will not be hammered while an account is pending approval.
install -m 0644 "${APP_DIR}/deploy/clinivexa-email-queue.cron" /etc/cron.d/clinivexa-email-queue

if systemctl list-unit-files | grep -q '^cron.service'; then
  systemctl restart cron
fi

echo "Clinivexa email automation installed."
echo "Queued emails will be retried automatically every minute when due."
