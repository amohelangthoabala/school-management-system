#!/usr/bin/env bash
#
# Move a server that is already set up from its IP address to a domain:
# adds the domain to the nginx site, gets a free HTTPS certificate for it
# (Let's Encrypt) and points the app's links at it. The IP keeps working.
#
# Point the domain's DNS A record at this server first, then:
#
#   sudo bash scripts/use-domain.sh leseli.example.com
#
# With Cloudflare's proxy on (orange cloud), set SSL/TLS to "Full (strict)"
# in Cloudflare; "Flexible" makes the browser loop between http and https.
#

set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SITE_CONF=/etc/nginx/sites-available/school-management-system
DOMAIN="${1:-}"

say() { printf '\n\033[1;34m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[1;31mStopped: %s\033[0m\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || fail "run it with sudo: sudo bash scripts/use-domain.sh $DOMAIN"
[[ -n "$DOMAIN" && ! "$DOMAIN" =~ ^[0-9.]+$ ]] || fail "give the domain: sudo bash scripts/use-domain.sh leseli.example.com"
[[ -f "$SITE_CONF" ]] || fail "no nginx site yet; run scripts/server-setup.sh first"
[[ -f "$APP_DIR/.env" ]] || fail "no .env in $APP_DIR"

APP_USER="$(stat -c %U "$APP_DIR")"
CLOUDFLARE=0

# Cloudflare's proxy addresses (https://www.cloudflare.com/ips/).
is_cloudflare() {
    [[ "$1" =~ ^104\.(1[6-9]|2[0-9]|3[01])\. || "$1" =~ ^172\.(6[4-9]|7[01])\. \
        || "$1" =~ ^188\.114\.(9[6-9]|10[0-9]|11[01])\. || "$1" =~ ^162\.15[89]\. \
        || "$1" =~ ^(141\.101|108\.162|173\.245|190\.93|197\.234|198\.41)\. \
        || "$1" =~ ^131\.0\.7[2-5]\. || "$1" =~ ^103\.(21|22|31)\. ]]
}
as_app() { sudo -u "$APP_USER" -H bash -c "cd '$APP_DIR' && $1"; }

say "Checking that $DOMAIN points here"
SERVER_IP="$(curl -fsS4 https://api.ipify.org || hostname -I | awk '{print $1}')"
DOMAIN_IP="$(getent ahostsv4 "$DOMAIN" | awk 'NR==1 {print $1}')"
if [[ -z "$DOMAIN_IP" ]]; then
    fail "$DOMAIN doesn't resolve yet. Add an A record pointing to $SERVER_IP, wait a few minutes and run this again."
elif is_cloudflare "$DOMAIN_IP"; then
    CLOUDFLARE=1
    echo "$DOMAIN goes through Cloudflare's proxy ($DOMAIN_IP); make sure its A record is $SERVER_IP."
elif [[ "$DOMAIN_IP" != "$SERVER_IP" ]]; then
    fail "$DOMAIN points to $DOMAIN_IP, but this server is $SERVER_IP. Fix the A record and run this again."
else
    echo "$DOMAIN -> $DOMAIN_IP"
fi

say "nginx: answering to $DOMAIN"
cp -a "$SITE_CONF" "$SITE_CONF.before-domain-$(date +%Y%m%d-%H%M%S)"
if ! grep -q "server_name[^;]*\b$DOMAIN\b" "$SITE_CONF"; then
    sed -i -E "s/^(\s*server_name)\s+/\1 $DOMAIN /" "$SITE_CONF"
fi
nginx -t
systemctl reload nginx

say "HTTPS certificate"
if ! command -v certbot >/dev/null; then
    apt-get update -qq
    apt-get install -y -qq certbot python3-certbot-nginx
fi
certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email --redirect

say "App links"
if grep -qE '^APP_URL=' "$APP_DIR/.env"; then
    sed -i "s|^APP_URL=.*|APP_URL=https://$DOMAIN|" "$APP_DIR/.env"
else
    echo "APP_URL=https://$DOMAIN" >> "$APP_DIR/.env"
fi
as_app "php artisan config:cache && php artisan route:cache"

say "Done. Open https://$DOMAIN"
if [[ $CLOUDFLARE == 1 ]]; then
    echo "In Cloudflare: SSL/TLS -> Overview -> set the mode to Full (strict)."
fi
