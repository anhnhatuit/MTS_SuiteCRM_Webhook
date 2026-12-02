#!/bin/bash
# Copy the MTS Webhook files from a SuiteCRM 8 instance into this package.
# Usage: ./sync_from_instance.sh [/path/to/suitecrm8]   (default below)
# The credential encryption key (custom/include/MTS_Webhook/encryption_key.php) is instance-specific
# and is NEVER copied.
set -euo pipefail

INSTANCE="${1:-/Users/apple/WorkSpace/Personal/SourceCode/suitecrm8}"
SRC="$INSTANCE/public/legacy"
PKG="$(cd "$(dirname "$0")" && pwd)"

FILES=(
  # Workflow action + credential encryption
  custom/modules/AOW_Actions/actions/actionMTS_Webhook.php
  custom/modules/AOW_Actions/actions/actionMTS_Webhook.js
  custom/modules/AOW_Actions/actions/actionMTS_Webhook.css
  custom/modules/AOW_Actions/actions/MTS_WebhookSecrets.php
  # Extensions: action registration, labels, encryption hook
  custom/Extension/modules/AOW_Actions/Ext/Actions/MTS_Webhook.php
  custom/Extension/modules/AOW_Actions/Ext/Language/en_us.MTS_Webhook.php
  custom/Extension/modules/AOW_Actions/Ext/Language/de_DE.MTS_Webhook.php
  custom/Extension/modules/AOW_Actions/Ext/LogicHooks/MTS_Webhook.php
  custom/Extension/application/Ext/Language/en_us.MTS_Webhook.php
  custom/Extension/application/Ext/Language/de_DE.MTS_Webhook.php
)

for f in "${FILES[@]}"; do
  mkdir -p "$PKG/$(dirname "$f")"
  cp -p "$SRC/$f" "$PKG/$f"
done

# Test tools (repo only, not part of the installable zip)
rsync -a --delete --exclude '__pycache__' --exclude '.DS_Store' \
  "$SRC/custom/modules/AOW_Actions/actions/MTS_Webhook_tests/" "$PKG/tests/MTS_Webhook_tests/"

echo "Synced ${#FILES[@]} files + tests from $SRC"
