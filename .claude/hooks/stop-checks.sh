#!/usr/bin/env bash
# Stop hook: run typecheck, lint and tests for resources/app in parallel.
# Exit 2 + stderr on failure sends Claude back to fix it.
# Skips when no code under resources/app changed since the last green run,
# and after 3 runs in a row within one stop-hook chain.
set -u

input=$(cat)
session=$(jq -r '.session_id // "default"' <<<"$input")
active=$(jq -r '.stop_hook_active // false' <<<"$input")

root="${CLAUDE_PROJECT_DIR:-$(git rev-parse --show-toplevel)}"
app="$root/resources/app"
state="${TMPDIR:-/tmp}/claude-stop-checks-$session"
mkdir -p "$state"

cd "$root" || exit 0

# Fingerprint of uncommitted code: tracked diff + untracked file contents.
changes=$(git status --porcelain -- resources/app)
[ -z "$changes" ] && exit 0
fp=$({ git diff HEAD -- resources/app; git ls-files -o --exclude-standard -z -- resources/app | xargs -0 shasum 2>/dev/null; } | shasum | cut -d' ' -f1)
[ "$fp" = "$(cat "$state/passed" 2>/dev/null)" ] && exit 0

# A fresh stop (not one Claude reached after a hook block) resets the streak.
[ "$active" = "true" ] || echo 0 >"$state/runs"
runs=$(( $(cat "$state/runs" 2>/dev/null || echo 0) + 1 ))
if [ "$runs" -gt 3 ]; then
	echo '{"systemMessage":"Stop checks still fail after 3 runs in a row. Skipped. Run them by hand: npm run typecheck && npm run lint && npm test (in resources/app)."}'
	exit 0
fi
echo "$runs" >"$state/runs"

cd "$app" || exit 0
npm run -s typecheck >"$state/typecheck.log" 2>&1 & p1=$!
npm run -s lint >"$state/lint.log" 2>&1 & p2=$!
npm test -s -- --reporter=dot >"$state/test.log" 2>&1 & p3=$!

failed=()
wait $p1 || failed+=(typecheck)
wait $p2 || failed+=(lint)
wait $p3 || failed+=(test)

if [ ${#failed[@]} -eq 0 ]; then
	echo "$fp" >"$state/passed"
	exit 0
fi

{
	echo "Stop checks failed (run $runs of 3): ${failed[*]}. Fix them before you finish."
	for c in "${failed[@]}"; do
		echo; echo "===== $c (resources/app: npm run $c) ====="
		tail -n 80 "$state/$c.log"
	done
} >&2
exit 2
