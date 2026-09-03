#!/usr/bin/env bash

set -u

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR" || exit

tests=(
  "php tests/sanitize_test.php"
  "php tests/diff_test.php"
  "php tests/functional_ui_test.php"
  "php tests/http_integration_test.php"
)

FAILED=0

for test_cmd in "${tests[@]}"; do
  echo ""
  echo "Running: ${test_cmd}"
  if ${test_cmd}; then
    echo "PASS: ${test_cmd}"
    continue
  fi

  FAILED=1
  echo "FAIL: ${test_cmd}"
done

echo ""
if [ "$FAILED" -eq 0 ]; then
  echo "All tests passed"
  exit 0
fi

echo "Some tests failed"
exit 1
