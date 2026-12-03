#!/usr/bin/env bash
set -euo pipefail

example=$(mktemp -d)
trap 'rm -rf "$example"' EXIT
revision=d179588d2bf58b512b18969e95d92a305851a953
curl -fsSL "https://codeload.github.com/yireo-training/YireoTraining_ExampleLokiAdminCmsPage/tar.gz/$revision" |
    tar -xz --strip-components=1 -C "$example"
EXAMPLE_MODULE="$example" bash "$(dirname "$0")/fixtures/install.sh"
