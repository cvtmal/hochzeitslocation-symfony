#!/bin/sh
# The dark-factory harness runs only under the claudepj profile (owner, 2026-12-12, until the
# owner says otherwise). The session's real profile shows in transcript_path, which lives under
# its config dir; CLAUDE_CONFIG_DIR can be overridden for subprocesses, so it is not checked.
in=$(cat)
case "$(printf '%s' "$in" | jq -r '.transcript_path // ""')" in
  "$HOME/.claudepj/"*) exit 0 ;;
esac
hit=$(printf '%s' "$in" | jq -r '
  if .hook_event_name == "UserPromptSubmit" then ((.prompt // "") | test("/dark-factory:"))
  elif .tool_name == "Bash" then ((.tool_input.command // "") | test("(^|[;&|(]\\s*)harness(\\s|$)"))
  elif .tool_name == "Skill" then ((.tool_input.skill // "") | startswith("dark-factory:"))
  else false end')
[ "$hit" = true ] || exit 0
echo "dark-factory runs only under the claudepj profile in this repo. Quit and restart with: CLAUDE_CONFIG_DIR=~/.claudepj claude" >&2
exit 2
