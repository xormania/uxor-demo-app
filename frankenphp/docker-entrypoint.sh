#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
	# Install the locked dependencies the first time PHP starts in a fresh clone
	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	# Build the stylesheet each time the server starts: var/ is the container's own volume, and TailwindBundle serves
	# only a built file. The first build in a volume downloads the pinned Tailwind binary into var/tailwind/.
	if [ "$1" = 'frankenphp' ] && ! timeout 300 php bin/console tailwind:build; then
		echo 'The stylesheet build failed: see the output above.' >&2
		exit 1
	fi

	# Display information about the current project, or about an error in its configuration
	php bin/console -V

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
