---
name: handoff
description: Write a session handoff entry for lotwise so the next session can resume with zero context. Use at the end of a working session, or when the user says "wrap up", "handoff", "save progress", or "update the history".
---

# Handoff — lotwise session continuity

Close out the current working session by recording state in the right docs so a
future session (or a fresh AI after a crash) can resume cleanly.

## Steps
1. **Append a new TOP entry** to `Documentation/SESSION-HISTORY.md` using the
   template below (newest first). Be factual and specific — names of files,
   exact commands, exact next step.
2. **Update `Documentation/04-roadmap.md`** checkboxes for anything completed or
   started.
3. **If a real decision was made**, append it to `Documentation/05-decisions.md`
   (D-00N · date · what · why).
4. **If the high-level status changed**, refresh the "Current status" block at
   the bottom of `CLAUDE.md`.
5. Tell the user a one-line summary of what you recorded.

## SESSION-HISTORY.md entry template
```markdown
## Session N — YYYY-MM-DD  ·  <short title>

### What this session did
- <decisions, discussion outcomes>

### What was built / changed (files)
- <path> — <what changed>

### Current state
- ✅ <what works> / ⚠️ <what doesn't yet>

### Exact next steps (in order)
1. <the very next concrete action>

### Blockers / open questions
- <anything blocking progress>
```

## Rules
- Newest entry goes at the TOP (under the header, above prior sessions).
- Never delete old entries — this is an append-only history.
- "Exact next steps" must be runnable/actionable, not vague.
