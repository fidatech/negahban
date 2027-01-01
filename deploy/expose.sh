#!/usr/bin/env bash
#
# Publish Negahban at https://negahban.kaarvia.com behind nginx with a
# Let's Encrypt cert. The app stays bound to 127.0.0.1:8099 — nginx is the
# only thing the internet can reach.
#
# Access model:
#   - If NEGAHBAN_ALLOW_IPS is set, nginx restricts to those IPs (private mode).
#   - If it is empty (the default now), the site is reachable by anyone with the
#     link, but the app itself is login-gated and registration is invite-code
#     only, so only people you invite can actually use it. It is also marked
#     noindex/nofollow (here and in robots.txt) so crawlers and Google skip it.
#
# A separate vhost file is used and `nginx -t` gates every reload, so Kaarvia's
# own config is never touched.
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

AV="/etc/nginx/sites-available/${DOMAIN}.conf"
EN="/etc/nginx/sites-enabled/${DOMAIN}.conf"

export DEBIAN_FRONTEND=noninteractive
command -v certbot >/dev/null 2>&1 || { apt-get update -qq; apt-get install -y -qq certbot; }

mkdir -p "$WEBROOT"

# Access control block: either an IP allowlist (private) or open to all.
if [ -n "$ALLOW_IPS" ]; then
  ACCESS_BLOCK=""
  for ip in ${ALLOW_IPS//,/ }; do
    ACCESS_BLOCK="${ACCESS_BLOCK}        allow ${ip};\n"
  done
  ACCESS_BLOCK="${ACCESS_BLOCK}        deny all;"
  ACCESS_DESC="restricted to: ${ALLOW_IPS}"
else
  ACCESS_BLOCK="        # open to anyone with the link (app is login + invite gated)"
  ACCESS_DESC="open by link (login + invite-code gated, noindex)"
fi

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

# --- Phase 3: final vhost — HTTPS proxy ------------------------------------
# A dedicated limit zone blunts brute-force against the now-public login.
# Defined in our own vhost map-free (http{}-level directive via conf.d).
cat >/etc/nginx/conf.d/negahban-ratelimit.conf <<'EOF'
limit_req_zone $binary_remote_addr zone=negahban_auth:10m rate=12r/m;
EOF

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
    server_name ${DOMAIN};

    ssl_certificate     ${CERT}/fullchain.pem;
    ssl_certificate_key ${CERT}/privkey.pem;

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Frame-Options DENY always;
    add_header X-Content-Type-Options nosniff always;
    # Keep the whole site out of search engines / crawlers.
    add_header X-Robots-Tag "noindex, nofollow, noarchive" always;

    # Rate-limit the auth endpoints specifically.
    location ~ ^/(login|register)$ {
        limit_req zone=negahban_auth burst=8 nodelay;
$(printf "%b" "$ACCESS_BLOCK")

        proxy_pass http://${UPSTREAM};
        proxy_http_version 1.1;
        proxy_set_header Host              \$host;
        proxy_set_header X-Real-IP         \$remote_addr;
        proxy_set_header X-Forwarded-For   \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
    }

    location / {
$(printf "%b" "$ACCESS_BLOCK")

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
echo " Access: ${ACCESS_DESC}"
echo " (app still bound to ${UPSTREAM}; nginx is the only exposure)"
echo "============================================================"
