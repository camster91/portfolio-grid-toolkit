#!/usr/bin/env bash
# Render the WordPress.org directory icon and banners from the SVG sources in
# design/brand/ into .wordpress-org/. Screenshots are real captures and are
# not made here.
#
# Needs rsvg-convert (librsvg; on macOS: brew install librsvg).
# The artwork asks for DM Sans, then Helvetica Neue, then Arial; whichever is
# installed first is used, so install DM Sans to match the other Ashbi plugins.
#
# Usage: bash scripts/build-wporg-art.sh
set -euo pipefail

repo_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
src="${repo_dir}/design/brand"
out="${repo_dir}/.wordpress-org"

command -v rsvg-convert >/dev/null || { echo "rsvg-convert not found (install librsvg)." >&2; exit 1; }
mkdir -p "${out}"

cp "${src}/icon.svg" "${out}/icon.svg"
for size in 128 256; do
    rsvg-convert -w "${size}" -h "${size}" "${src}/icon.svg" -o "${out}/icon-${size}x${size}.png"
done
rsvg-convert -w 772 -h 250 "${src}/banner.svg" -o "${out}/banner-772x250.png"
rsvg-convert -w 1544 -h 500 "${src}/banner.svg" -o "${out}/banner-1544x500.png"

ls -l "${out}"/icon* "${out}"/banner*
