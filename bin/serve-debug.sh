#!/usr/bin/env bash
cd "$(dirname "$0")/.." || exit 1
exec php \
  -dxdebug.mode=debug,develop \
  -dxdebug.start_with_request=yes \
  -dxdebug.client_host=127.0.0.1 \
  -dxdebug.client_port=9003 \
  -S "localhost:${1:-8099}" -t public
