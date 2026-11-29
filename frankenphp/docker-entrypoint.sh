#!/bin/sh
set -e

if [ "$1" = 'frankenphp' ] || [ "$1" = 'php' ] || [ "$1" = 'bin/console' ]; then
	# Install the locked dependencies the first time PHP starts in a fresh clone
	if [ -z "$(ls -A 'vendor/' 2>/dev/null)" ]; then
		composer install --prefer-dist --no-progress --no-interaction
	fi

	# Display information about the current project, or about an error in its configuration
	php bin/console -V

	echo 'PHP app ready!'
fi

exec docker-php-entrypoint "$@"
