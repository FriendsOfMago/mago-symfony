set dotenv-load := false

# Set MAGO=/path/to/mago to run checks against a different binary.
mago := env_var_or_default("MAGO", "vendor/bin/mago")

# The Zensical version that builds the docs site.
zensical := "0.1.1"

validate:
    composer validate --strict --no-check-publish

syntax-check:
    find src bin resources tests -name '*.php' -print0 | xargs -0 -n1 php -l
    php -l bin/mago-symfony-worker

check-spec:
    php tests/check-spec.php

docs-test:
    php tests/docs-test.php

test:
    MAGO_BIN={{mago}} php tests/run.php

# Runs the CodSpeed benchmark suite. Needs `pip install -r bench/requirements.txt`.
bench:
    python3 -B -m pytest -p no:cacheprovider bench/test_benchmarks.py --codspeed

# Installs the pinned Zensical version into .venv when missing or outdated.
docs-env:
    test "$(.venv/bin/zensical --version 2>/dev/null)" = "{{zensical}}" || (python3 -m venv .venv && .venv/bin/pip install --quiet "zensical=={{zensical}}")

# Builds the docs site into site/ and fails on any broken link or anchor.
docs-build: docs-env
    .venv/bin/zensical build --strict

# Serves the docs site with live reload on http://127.0.0.1:8000.
docs: docs-env
    .venv/bin/zensical serve

check-ci: validate syntax-check check-spec test docs-build
