# Reading the Performance view

> **Draft — outline.** Each section is filled in against the timing and memory collector's real
> output as it lands, then checked against the rendered view and against field apps before it is
> published. A number read wrongly is worse than no number: every definition here must match what
> the collector measures.

Task-shaped, like the Queries guide: **find the slow phase, read it as a pointer to code, fix,
confirm in the next request.**

## 1. The phases

- Mount (the first render) versus Hydrate (every update), then Updates, Actions, Render, Dehydrate.
- Measured boundary to boundary; they add up to the component's total.
- A phase that did not happen is absent, not zero.

Real timings, from the demo's `/harbor` page (companion at unit 4, 2026-10-07):

```json
"ship-log":     { "mount_ms": 8.743, "render_ms": 1.112, "view_ms": 0.579, "dehydrate_ms": 0.362, "total_ms": 10.326 }
"voyage-board": { "mount_ms": 0.1,   "render_ms": 3.005, "view_ms": 2.472, "dehydrate_ms": 0.1,   "total_ms": 3.273 }
```

and an update of the first one — no property update, no action, so neither phase appears:

```json
"ship-log":     { "hydrate_ms": 1.246, "render_ms": 0.156, "view_ms": 0.069, "dehydrate_ms": 0.095, "total_ms": 1.497 }
```

## 2. View inside Render

- Why View is not a sixth phase.
- Render minus View is the time spent in the component's own `render()` method.

## 3. A slow phase points at code

- Hydrate → model-bound public properties re-queried on every update; the alternatives (an id and
  a computed property, `#[Locked]`). On Livewire 4 with PHP 8.4+ the model is restored lazily, so
  that query moves to the phase that first uses the property — Hydrate gets shorter, and the phase
  that touches the model pays for it.
- Updates → `updating*` / `updated*` hooks.
- Actions → the method itself.
- Render minus View → queries built in `render()`.
- View → lazy loads in the template, heavy Blade, many children.
- Dehydrate → large public state — also what the Requests tab's payload-size warnings point at.

## 4. Totals

- A parent's total includes its children's; rows are never added together.
- The request duration is the only total.
- Why time and memory are inclusive while queries are exclusive.

## 5. Memory

- The request's **peak** versus a component's **net memory change**: signed, inclusive of
  children, not a peak, not "the component's memory". The same page's request block:
  `{ "duration_ms": 186.684, "memory": { "peak_allocated_bytes": 10485760 } }`.
- What a negative value means.
- Long-running workers (Octane, FrankenPHP worker mode): how the request peak is reset at the
  request boundary on PHP 8.2+, and why it is absent on PHP 8.1 under a worker.

## 6. Debug mode does not change the numbers

- The numbers mean the same with `APP_DEBUG` on or off.
- How they relate to Livewire's own profiler, for anyone who has seen it.

## 7. Outside the measurement

- Middleware and routing: in the request duration, in no component.
- Anything that runs after the response is built.
- Queued work.

## 8. Queries and Performance together

- A query row's `phase` and `origin` read against the slow phase of the same component.
- One worked example, before and after.
