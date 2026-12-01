#!/usr/bin/env bash
# Rappel contextuel ; le vrai refus de commit est le hook Git, et la CI
# rejoue le contrat même si le commit a été créé par API.
set -u
input=$(cat)
if ! command -v jq >/dev/null 2>&1; then
  echo "performance-reminder : jq absent, appliquer le skill via CLAUDE.md." >&2
  exit 0
fi
cmd=$(printf '%s' "$input" | jq -r '.tool_input.command // empty')
if printf '%s\n' "$cmd" | grep -qE '(git[[:space:]]+(commit|merge|push)|gh[[:space:]]+pr[[:space:]]+(create|merge|ready)|klassci[[:space:]]+(pull|deploy)|tenant:deploy)'; then
  jq -n --arg msg "Performance proactive obligatoire : relire .claude/rules/performance-proactive.md et le skill, inspecter les dependances liees, corriger les defauts surs, joindre preuves/trailers. Avant merge/deploiement, verifier CI et revue thermo sur le SHA courant." '{hookSpecificOutput:{hookEventName:"PreToolUse",additionalContext:$msg}}'
fi
exit 0
