.PHONY: install test test-unit test-integration lint stan stan-baseline release clean

install:
	composer install

test:
	vendor/bin/phpunit

test-unit:
	vendor/bin/phpunit --testsuite=Unit

test-integration:
	vendor/bin/phpunit --testsuite=Integration

lint:
	@find src tests -name "*.php" -print0 | xargs -0 -n1 php -l > /dev/null && echo "OK: lint clean"

stan:
	vendor/bin/phpstan analyse --memory-limit=2G

stan-baseline:
	vendor/bin/phpstan analyse --memory-limit=2G --generate-baseline

release:
	bash bin/build-release.sh

clean:
	rm -rf build/ vendor-scoped/ .phpunit.cache/ .phpstan-cache/
