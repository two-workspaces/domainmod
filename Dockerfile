# The official DomainMOD image (PHP 8.5, Apache), pinned to a release. The wrapper adds what
# Railway needs: DomainMOD's own installer is finished before the site opens, so no visitor
# can become its administrator; database upgrades run on start; sessions and restore files
# live on a volume; Apache trusts Railway's edge and is sized from the plan's memory; and a
# page says what to fix instead of a crash loop.
FROM domainmod/domainmod:5.01.0

# The image copies the app into place on every start; here that is done once, and temp/ (the
# folder restores use) points at the volume.
RUN set -eux; \
	cp -a /var/www/new_version/. /var/www/html/; \
	mkdir -p /usr/local/share/railway; \
	mv /var/www/html/temp /usr/local/share/railway/temp; \
	rm -rf /var/www/new_version/*; \
	ln -s /data/temp /var/www/html/temp; \
	chown -R domainmod:domainmod /var/www/html; \
	a2enmod remoteip >/dev/null

COPY railway/setup.php railway/notice.php /usr/local/share/railway/
COPY railway/apache.conf /etc/apache2/conf-enabled/zz-railway.conf
COPY --chown=domainmod:domainmod railway/top.php /var/www/html/helpers/top.php
COPY --chmod=0755 railway/railway-notice railway/railway-entrypoint /usr/local/bin/

# The wrapper calls the image's entrypoint for one thing, writing config.inc.php, and the
# installer by its form fields. The build stops when a new version changes either: compare
# them before bumping.
RUN set -eux; \
	cd /var/www/html; \
	for f in /usr/local/share/railway/*.php helpers/top.php; do php -l "$f"; done; \
	bash -n /usr/local/bin/railway-entrypoint; \
	grep -q 'config.SAMPLE.inc.php' /usr/local/bin/entrypoint.sh; \
	for f in new_language:language new_currency:currency new_timezone:timezone new_admin_:administrator new_system_email:email-system; do \
		grep -q "${f%%:*}" "install/${f#*:}/index.php"; done

ENTRYPOINT ["railway-entrypoint"]
CMD []
STOPSIGNAL SIGTERM
