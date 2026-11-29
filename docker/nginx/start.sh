#!/bin/sh
set -eu
# Generated only in this disposable local/test container. Never reuse production TLS.
umask 077
mkdir -p /etc/nginx/local-tls
if [ ! -s /etc/nginx/local-tls/key.pem ] || [ ! -s /etc/nginx/local-tls/cert.pem ]; then
  openssl req -x509 -newkey rsa:2048 -nodes -days 7 -subj /CN=localhost -addext 'subjectAltName=DNS:localhost,DNS:nginx,IP:127.0.0.1' -keyout /etc/nginx/local-tls/key.pem -out /etc/nginx/local-tls/cert.pem
fi
