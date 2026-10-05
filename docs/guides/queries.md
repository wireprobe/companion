# Reading the Queries view

> **Draft — outline.** Each section is filled in against the query collector's real output as it
> lands, then checked against the rendered view and against field apps before it is published.
> Examples must be real payloads, not invented numbers.

The guide is task-shaped: **find the problem, read the row, apply the fix, confirm in the next
request.**

## 1. Shapes and variants

- A row is a statement **shape** (the SQL with its values taken out); under it, its **variants**
  (one per distinct statement + bindings).
- What `count` and `distinct` say together: `count 6, distinct 6` versus `count 6, distinct 1`.
- Variants are capped; what the "more" marker means, and that the counts stay exact past the cap.

## 2. The two labels, and their different fixes

- **N+1 suspected** → eager loading: `with()`, `load()`, `loadMissing()`.
- **Repeated query** → memoize, a computed property, or a cache.
- The thresholds, stated.
- A label is a suspicion the payload's counts support, never a verdict.

## 3. N+1 across components

- Twenty children each loading their own model: why no single row shows it.
- Where the cross-component block shows it.
- The fix is not `with()` on the child: load the models in the parent and pass them down instead
  of ids — and what that costs in snapshot size (the Requests tab shows it).

## 4. Reading `phase`

- `render` — the lazy load is in the template.
- `hydrate` — a model-bound public property is re-queried on every update, and what to do about it.
- `update` — an `updating*` / `updated*` hook.
- `mount`, `call` — the component's own code.

## 5. `origin` — "first seen at"

- It is the first execution's line, not every execution's.
- Why a Blade origin may carry no line.
- Why a row may have no origin at all.

## 6. Execution order

- First-seen order, and spotting a loop between the queries around it.

## 7. Slowest versus mean

- When one outlier is the whole story.

## 8. Attribution

- A child's queries are the child's alone (exclusive), while a parent's time and memory include
  its children (inclusive).
- Request-level rows: middleware, the gate's user lookup, persistent middleware.

## 9. Withheld rows

- Framework credential tables (sessions, cache and locks, queue and failed jobs, job batches,
  password resets, Sanctum/Passport tokens, notifications) and application rules.
- Why their counts are still exact while their SQL and bindings are not sent.

## 10. What the view does not catch

- A loop of raw statements with inlined numbers (normalization covers single-quoted strings only).
- Whatever runs after the response is built (the full-page block's horizon).
- Values past the variants cap.
- How each of these absences looks in the panel.

## 11. Worked example

- One demo request end to end, before and after the fix, with the numbers from both requests.
