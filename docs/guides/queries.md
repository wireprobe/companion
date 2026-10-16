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

Real rows, from the demo's `/harbor` page (companion at unit 4, 2026-10-07):

```json
{ "sql": "select \"value\" from \"harbor_settings\" where \"key\" = ? limit 1",
  "count": 3, "distinct": 1, "time_ms": 0.14, "max_ms": 0.08, "first_seq": 1, "phase": "mount",
  "origin": { "file": "app/Livewire/ShipLog.php", "line": 29 },
  "variants": [ { "bindings": ["tide"], "count": 3, "time_ms": 0.14 } ] }
```

One identical query, three times: **repeated** (`distinct: 1`), not an N+1.

```json
{ "sql": "select * from \"ships\" where \"ships\".\"id\" = ? limit 1",
  "count": 12, "distinct": 6, "phase": "render",
  "origin": { "file": "resources/views/livewire/voyage-board.blade.php" },
  "variants": [ { "bindings": [1], "count": 2 }, { "bindings": [2], "count": 2 }, "…four more" ] }
```

Twelve executions for six values, in the template: **N+1-shaped**, and each value loaded twice.

## 2. The two labels, and their different fixes

- **N+1 suspected** → eager loading: `with()`, `load()`, `loadMissing()`.
- **Repeated query** → memoize, a computed property, or a cache.
- The thresholds, stated.
- A label is a suspicion the payload's counts support, never a verdict.

## 3. N+1 across components

- Twenty children each loading their own model: why no single row shows it.
- Where the cross-component block shows it. From the same page:

```json
"across": [
  { "sql": "select * from \"ships\" where \"ships\".\"id\" = ? limit 1",
    "count": 18, "distinct": 6, "components": 7, "time_ms": 0.33 } ]
```

  No single row says 18; seven components each loaded ships on their own.
- The fix is not `with()` on the child: load the models in the parent and pass them down instead
  of ids — and what that costs in snapshot size (the Requests tab shows it).

## 4. Reading `phase`

- `render` — the lazy load is in the template.
- `hydrate` — a model-bound public property is re-queried on every update, and what to do about it.
  **Except on Livewire 4 with PHP 8.4+:** there Livewire restores the model as a lazy proxy, so its
  query runs where the property is first *used* — often `render` — and not at all on an update
  that never touches it. The row's `phase` says which; the advice changes with it.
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
- Why their counts are still exact while their SQL and bindings are not sent. Every page with the
  database session driver shows these two request-level rows, values withheld, counts exact:

```json
{ "sql": "select * from \"sessions\" where \"id\" = ? limit 1",
  "count": 2, "distinct": 1, "withheld": "credentials", "table": "sessions" }
```

  `count: 2` is the framework itself: the handler reads the session at the start of the request
  and again before writing it.

## 10. What the view does not catch

- A loop of raw statements with inlined numbers (normalization covers single-quoted strings only).
- Whatever runs after the response is built (the full-page block's horizon). An update's
  horizon is earlier: its payload is built when Livewire builds the update response, so the
  middleware that unwinds after it — the session save is the one every request has — never
  appears in it, while a full page load shows that same write as a withheld `sessions` row.
- Values past the variants cap.
- How each of these absences looks in the panel.

## 11. Worked example

- One demo request end to end, before and after the fix, with the numbers from both requests.
