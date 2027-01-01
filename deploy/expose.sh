#!/usr/bin/env bash
#
# Publish Negahban at https://negahban.kaarvia.com behind nginx, with a
# Let's Encrypt cert and an IP allowlist. The app itself stays bound to
# 127.0.0.1:8099 — nginx is the only thing the internet can reach, and it
# only lets the allowlisted IPs through.
#
# A separate vhost file is used and `nginx -t` gates every reload, so
# Kaarvia's own config is never at risk.
#
set -euo pipefail

DOMAIN="${NEGAHBAN_DOMAIN:-negahban.kaarvia.com}"
UPSTREAM="127.0.0.1:8099"
ALLOW_IPS="${NEGAHBAN_ALLOW_IPS:-}"
EMAIL="${CERTBOT_EMAIL:-info@fida.af}"
WEBROOT="/var/www/negahban-acme"

if ! command -v nginx >/dev/null 2>&1; then
  echo "ERROR: nginx not found. Kaarvia may be served by Apache/other — tell me and I'll adapt this step."
  exit 1
fi
if [ -z "$ALLOW_IPS" ]; then
  echo "ERROR: NEGAHBAN_ALLOW_IPS is empty. Set it to the IP(s) allowed to reach the dashboard."
  exit 1
fi

AV="/etc/nginx/sites-available/${DOMAIN}.conf"
EN="/etc/nginx/sites-enabled/${DOMAIN}.conf"

export DEBIAN_FRONTEND=noninteractive
command -v certbot >/dev/null 2>&1 || { apt-get update -qq; apt-get install -y -qq certbot; }

mkdir -p "$WEBROOT"

# Build allow/deny block from the space/comma-separated IP list.
ALLOW_BLOCK=""
for ip in ${ALLOW_IPS//,/ }; do
  ALLOW_BLOCK="${ALLOW_BLOCK}        allow ${ip};\n"
done
ALLOW_BLOCK="${ALLOW_BLOCK}        deny all;"

# --- Phase 1: HTTP vhost that only serves the ACME challenge ---------------
cat >"$AV" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};
    location ^~ /.well-known/acme-challenge/ { root ${WEBROOT}; allow all; }
    location / { return 404; }
}
EOF
ln -sf "$AV" "$EN"
nginx -t
systemctl reload nginx

# --- Phase 2: obtain the certificate (webroot; does not rewrite our vhost) --
certbot certonly --webroot -w "$WEBROOT" -d "$DOMAIN" \
  --non-interactive --agree-tos -m "$EMAIL" --keep-until-expiring

CERT="/etc/letsencrypt/live/${DOMAIN}"
if [ ! -f "${CERT}/fullchain.pem" ]; then
  echo "ERROR: no certificate for ${DOMAIN}. Check the DNS A record points here (DNS-only) and port 80 is open."
  exit 1
fi

# --- Phase 3: final vhost — HTTPS proxy with the IP allowlist ---------------
cat >"$AV" <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name ${DOMAIN};
    location ^~ /.well-known/acme-challenge/ { root ${WEBROOT}; allow all; }
    location / { return 301 https://\$host\$request_uri; }
}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name ${DOMAIN};

    ssl_certificate     ${CERT}/fullchain.pem;
    ssl_certificate_key ${CERT}/privkey.pem;

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;

    location / {
$(printf "%b" "$ALLOW_BLOCK")

        proxy_pass http://${UPSTREAM};
        proxy_http_version 1.1;
        proxy_set_header Host              \$host;
        proxy_set_header X-Real-IP         \$remote_addr;
        proxy_set_header X-Forwarded-For   \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }
}
EOF

nginx -t
systemctl reload nginx

echo ""
echo "============================================================"
echo " Negahban is now live at: https://${DOMAIN}"
echo " Reachable only from: ${ALLOW_IPS}"
echo " (app still bound to ${UPSTREAM}; nginx is the only exposure)"
echo "============================================================"
