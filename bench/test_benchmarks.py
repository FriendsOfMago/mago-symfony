import os
from pathlib import Path
import subprocess

import pytest


ROOT = Path(__file__).resolve().parents[1]
PHP = os.environ.get("PHP_BINARY", "php")
TASKS = [
    "analyze",
    "service_map_load",
    "container_class_id",
    "container_map_id",
    "container_flag_throw",
    "container_flag_null",
    "container_flag_builder_0",
    "container_flag_union",
    "container_unknown",
    "root_node",
    "config_children",
    "config_scalar_node",
    "config_node_literal",
    "config_prototype",
    "config_proto_shortcut",
    "config_validate",
    "config_end_tracked",
    "config_end_builder",
    "config_end_node",
    "config_chain_full",
    "hook_root_scalar",
    "hook_root_array",
]


@pytest.fixture(scope="module")
def php_runner():
    # One long-lived PHP process runs every task, so PHP startup, autoloading, and fixture
    # setup stay out of the measured time.
    process = subprocess.Popen(
        [PHP, "bench/run-local.php", "--serve", "--iterations=20000"],
        cwd=ROOT,
        stdin=subprocess.PIPE,
        stdout=subprocess.PIPE,
        text=True,
        bufsize=1,
    )

    def run(task):
        process.stdin.write(task + "\n")
        process.stdin.flush()
        reply = process.stdout.readline()
        if reply != "ok\n":
            raise RuntimeError(f"PHP benchmark runner failed on {task!r}: {reply!r}")

    yield run

    process.stdin.close()
    process.wait(timeout=60)


@pytest.mark.parametrize("task", TASKS)
@pytest.mark.benchmark(max_rounds=10)
def test_benchmarks(benchmark, php_runner, task):
    benchmark(php_runner, task)
