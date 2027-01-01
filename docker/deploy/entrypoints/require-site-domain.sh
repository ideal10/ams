#!/bin/sh
# The Admin pages import the Site's routes, which exist only on a domain listed
# in APP_SITE_DOMAINS that also serves Admin (APP_ADMIN_DOMAINS, or every
# APP_DOMAIN when unset or empty). Without one the boot build fails, so say why first.
set -f

admin_domains=",$(printf '%s' "${APP_ADMIN_DOMAINS:-${APP_DOMAIN:-}}" | tr -d ' '),"

for domain in $(printf '%s' "${APP_SITE_DOMAINS:-}" | tr ',' ' '); do
    case "$admin_domains" in
        *",$domain,"*) exit 0 ;;
    esac
done

echo "APP_SITE_DOMAINS must list a domain that serves Admin (one of APP_ADMIN_DOMAINS, or of APP_DOMAIN when that is unset). The frontend cannot be built without it: see docs/deployment.md." >&2
exit 1
