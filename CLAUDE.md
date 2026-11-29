@AGENTS.md

## Claude Code only

- For a change that touches more than one file, present a plan first and wait
  for approval before editing files.
- For broad searches across the codebase, use the Explore subagent so the
  main context stays small.
- Don't edit `.claude/settings.json`. If a task needs a new permission, ask.
