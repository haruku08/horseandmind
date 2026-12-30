# Implementation Plan: crm-look

Status: **draft for review** (30 Dec 2026). Implements [`spec/SPEC-crm-look.md`](../spec/SPEC-crm-look.md) (approved 30 Dec 2026). Tasks: section «crm-look» in [`tasks/todo.md`](todo.md). The older [`plan.md`](plan.md) (backend-core) still has open items and stays untouched.

## Overview

The CRM gets its new look in slices. First the safety net and the separate preview, then the shared parts (tokens, components, shell, dialogs), then screen by screen. The three most used screens come first, so the owner can judge the direction before the rest follows. Nothing reaches the live CRM before the last phase.

## Architecture decisions

- **All work stays on the work branch.** `main` gets one commit early (the preview workflow) and everything else only after approval.
- **Preview workflow.** GitHub Pages only accepts deployments that run from `main`. So a small workflow notices a push to the work branch, and `pages.yml` on `main` reacts to it (`workflow_run`) and builds both versions: `main` → `/horseandmind/`, work branch → `/horseandmind/neu/`. Branch code is built in a job without publishing rights. The branch name is fixed in the file.
- **No live deploy from the preview commit.** Its message carries `[skip ci]`, so the push to `main` starts neither the live deploy nor the demo build.
- **Old and new styles side by side while building.** `crm-components.css` loads after `admin.css`; each screen's old rules are deleted once its last user is gone. Only `.field`, `.tag` and `.progress` exist under the same name in both; they are switched in T3 in one step.
- **Baseline before the first change.** The content list of every screen is recorded from today's build and committed as a test fixture (example data only).
- **`admin.js` stays one file.** Splitting it would mix a rebuild into a look change.

## Dependencies

```
T1 preview workflow      T2 baseline + look checks
                          └─ T3 tokens, components, shell
                              ├─ T4 dialogs, messages, loading
                              ├─ T5 Heute + Aufgaben ─┐
                              └─ T6 Kontakte ─ T7 Kontakt ─┤→ CHECKPOINT B: owner judges the direction
                                   T8 Buchungen · T9 Kalender + Camps · T10 Stall + Team ┐
                                   T11 Rundmails · T12 Imports, Konto · T13 Login ───────┤→ T14 full check
                                                                                          └─ T15 go-live
```

## Phases and checkpoints

| Phase | Tasks | Must hold before going on |
|---|---|---|
| A – Ground | T1–T4 | Preview address shows the branch; live CRM unchanged; every dialog confirmed and cancelled once; content check green |
| B – Main screens | T5–T7 | **Owner looks at Heute, Kontakte and a contact in the preview and says whether the direction is right** |
| C – Other screens | T8–T13 | All screens on the new components, content check green, no old class left |
| D – Release | T14–T15 | Owner and Manuela approve the preview; then merge |

Two stops for the owner: after phase B and before the merge.

## Risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Something moves or disappears unnoticed | High | Content check on every screen after each task; workflow run in the browser |
| A dialog confirms by accident, or no longer asks | High | T4 tests each of the 16: confirm acts, cancel changes nothing; send and delete safeguards tested separately |
| Asking becomes asynchronous (the browser's `confirm()` was not), so a double tap could act twice | High | Button locked while a dialog is open or a save runs; tested with a double click |
| The preview workflow does not trigger as planned | Medium | T1 is first; fallback: start the workflow by hand from the Actions tab |
| An urgent fix is needed on the live CRM meanwhile | Medium | Fix on `main` as usual, then merge `main` into the work branch |
| Demo hides problems of the real CRM (login, long names, 354 contacts) | Medium | T13 and T14 run against the local PHP API with generated contacts |
| Preview and current demo share the browser's example data | Low | Same data format, nothing breaks; mentioned to testers |
| Browsers keep old CSS after go-live | Low | File addresses already carry the build id |

## Open questions

None. Both questions of the spec were answered with yes (30 Dec 2026).
