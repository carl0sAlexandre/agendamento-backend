#!/usr/bin/env bash
# Sobe a API com Xdebug ligado. No VS Code, inicie antes a configuração
# "Escutar Xdebug" para os breakpoints pararem.
# Uso: bin/serve-debug.sh [porta]   (padrão: 8099)
cd "$(dirname "$0")/.." || exit 1
exec php \
  -dxdebug.mode=debug,develop \
  -dxdebug.start_with_request=yes \
  -dxdebug.client_host=127.0.0.1 \
  -dxdebug.client_port=9003 \
  -S "localhost:${1:-8099}" -t public
