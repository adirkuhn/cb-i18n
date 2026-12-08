#!/usr/bin/env bash
# Builds dist/<slug>.zip and dist/cb-hub.json (contract: cb-hub openapi.yaml, Manifest).
# Usage: .github/build-release.sh <slug> <main-file> <tag>
set -euo pipefail
slug="$1"; main="$2"; tag="$3"

header() { sed -n "s/^[[:space:]/*#@]*$1:[[:space:]]*//p" "$main" | head -1 | tr -d '\r' | sed 's/[[:space:]]*$//'; }
version="$(header 'Version')"
if [ "$tag" != "v$version" ] && [ "$tag" != "$version" ]; then
  echo "Tag $tag does not match the plugin Version header $version" >&2
  exit 1
fi
requires_php="$(header 'Requires PHP')"
requires_wp="$(header 'Requires at least')"

if [ -f composer.json ] && jq -e '(.require // {}) | keys | map(select(. != "php" and (startswith("ext-") | not))) | length > 0' composer.json >/dev/null; then
  composer install --no-dev --optimize-autoloader --no-interaction --quiet
fi

stage="$(mktemp -d)"
mkdir -p "$stage/$slug" dist
excludes="$(mktemp)"
printf '%s\n' .git .github .gitignore .gitattributes .distignore dist tests phpunit.xml.dist phpunit.xml .phpunit.result.cache .phpunit.cache node_modules > "$excludes"
[ -f .distignore ] && grep -v '^[[:space:]]*\(#\|$\)' .distignore | sed 's#^/##' >> "$excludes"
rsync -a --exclude-from="$excludes" ./ "$stage/$slug/"
(cd "$stage" && zip -qr "$OLDPWD/dist/$slug.zip" "$slug")

sha256="$(sha256sum "dist/$slug.zip" | cut -d' ' -f1)"
jq -n --arg slug "$slug" --arg version "$version" --arg package "$slug.zip" --arg sha256 "$sha256" \
  --arg php "$requires_php" --arg wp "$requires_wp" \
  '{slug: $slug, version: $version, package: $package, sha256: $sha256,
    requires_php: (if $php == "" then null else $php end), requires_wp: (if $wp == "" then null else $wp end)}' \
  > dist/cb-hub.json
cat dist/cb-hub.json
