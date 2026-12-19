#!/usr/bin/env bash
# Builds the distributable WordPress plugin zip.
#
# Requirements: Node.js 20+, pnpm 12+, PHP 8.2+ with the zip extension.
# Tests (not part of this script) additionally require Composer dev packages.
set -euo pipefail
cd "$(dirname "$0")"

echo "==> Installing JavaScript dependencies"
pnpm install --frozen-lockfile

echo "==> Building admin assets"
pnpm build

echo "==> Generating translation template"
php bin/make-pot.php

echo "==> Packaging plugin zip"
php bin/build-zip.php

echo "Done. Upload dist/woo-ai-copilot-1.0.0.zip from WordPress Plugins → Add New."
