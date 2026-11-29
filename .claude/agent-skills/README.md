# agent-skills (vendored)

Copied from https://github.com/addyosmani/agent-skills, commit e997ac5 (v0.6.18), MIT licence (see LICENSE), on 29 Nov 2026.

- `.claude/skills/` – the skills (e.g. `spec-driven-development`, `planning-and-task-breakdown`)
- `.claude/commands/` – slash commands `/spec`, `/plan`, `/build`, `/test`, `/review`, `/ship`, `/code-simplify`, `/a11y`, `/webperf`, `/constraints` (the plugin prefix `agent-skills:` was removed so they point to the project skills)
- `.claude/agents/` – reviewer subagents
- `references/` – shared checklists the skills mention as `references/shared/…`

Not copied: the plugin's hooks (scripts that run automatically), evals, docs. To update, copy the same folders from a newer commit.
