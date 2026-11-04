# Reading the Performance view

> **Draft — checked against the rendered panel (M6.3, 2026-11-04).** Every label and definition
> below is what the panel shows and what the collector measures. The numbers are real payloads
> from the demo app's `/harbor` page (Livewire 3.8.11, companion `8557c7c`, SQLite), re-captured
> for this draft; timings are the median of five runs unless a single payload is quoted. M6.4
> corrects this draft against field apps before it is published. A number read wrongly is worse
> than no number.

Task-shaped, like the Queries guide: **find the slow phase, read it as a pointer to code, fix,
confirm in the next request.**

## Where the view is

In the Wireprobe panel's **Server** tab, pick a payload and choose **Performance**. One row per
component the request touched: its name and short id, a **Phases** bar, **Total (ms)** and **Net
memory change**. **Sort** orders by **Total** (largest first, the default) or **Order** (as the
request met them). Children sit under their parent, indented; a parent's row says *6 children*
and folds them away with its chevron. **Effects** — the jobs, mail and notifications the request
dispatched — follow the list.

Click a row (or move with the arrow keys) and **Details**, beside the list or below it when the
panel is narrow, shows that component: who it is, its phases one per line, its children and its
queries.

The same phases block appears inside each request in the **Requests** tab, under **Server
timing · as the companion measured it**, for each component that request touched.

## 1. The phases

| Phase | Starts | Contains |
|---|---|---|
| **Mount** | before the component's `boot()` / `mount()` — first render only | the component's own `boot`, `mount`, `booted` and Livewire's mount hooks |
| **Hydrate** | when Livewire starts restoring it — every update | restoring public properties from the snapshot (model queries included) and the hydrate hooks |
| **Updates** | after Hydrate | applying the update's property changes: your `updating*` / `updated*` hooks |
| **Actions** | after Updates | the called methods, in practice the methods themselves |
| **Render** | after the last of the above | the component's `render()` method and the view, including every child mounted from the template |
| **Dehydrate** | after Render | the dehydrate hooks and the snapshot; on a page load also writing the snapshot into the HTML |

A component has Mount or Hydrate, never both: Mount on the request that first renders it,
Hydrate on every update after. The phases are measured boundary to boundary, each starting where
the previous one ended, so **they add up to the component's total** — the legend says so: *Phases
are measured boundary to boundary and add up to the total; View is measured directly and sits
inside Render.* A phase that did not happen is absent, not zero: an update with no property
change has no Updates.

Details lists them with their share of the total. The demo's `voyage-board` on a page load
(one payload):

```
Mount        0.07    4%
Render       1.40   86%
  View inside Render   1.06
Dehydrate    0.15    9%
Total        1.62   ms
```

and `ship-log` on a **count cargo** update — Hydrate instead of Mount, Actions for the method,
no Updates because no property changed:

```json
"ship-log": { "hydrate_ms": 0.171, "call_ms": 1.135, "render_ms": 0.149, "view_ms": 0.069,
              "dehydrate_ms": 0.086, "total_ms": 1.541 }
```

The two-decimal numbers the panel prints can be off by 0.01 from their sum; the payload's own
values add up.

## 2. View inside Render

**View** is the time spent rendering the component's Blade view — Livewire's own view render,
measured as a span inside **Render**. It is not a sixth phase and is never added: in the bar it is
the hatched end of Render, and in Details it is indented under Render, *View inside Render*.

**Render minus View** is the time spent in the component's own `render()` method before the view:
building queries, preparing data. For `voyage-board` above: Render 1.40, View 1.06, so 0.34 ms in
`render()` and 1.06 ms in the template.

## 3. A slow phase points at code

- **Hydrate** → model-bound public properties, re-queried on every update. Keep the id in a public
  property (`#[Locked]`, so the browser cannot change it) and load the model in a `#[Computed]`
  property, which queries only on the requests that read it. On Livewire 4 with PHP 8.4+ the
  model is restored lazily, so its query moves to the phase that first uses the property —
  Hydrate gets shorter, and that phase pays instead.
- **Updates** → your `updating*` / `updated*` hooks.
- **Actions** → the method itself. The demo's `survey` action: Actions **14.92 ms** of a 15.34 ms
  total, one slow query.
- **Render minus View** → queries and work in `render()`.
- **View** → the template: lazy-loaded relations, heavy Blade, many child components.
- **Dehydrate** → large public state, serialized into the snapshot every time — also what the
  Requests tab's payload-size warnings point at.

The Queries view says which: every query row names the phase it first ran in, in these same
words (*mount*, *hydrate*, *updates*, *actions*, *render*, *dehydrate*), and the file and line.

## 4. Totals

- **A parent's total includes its children's.** A child mounted from the parent's template runs
  inside the parent's Render — inside its View, for a child in the template. The demo's
  `crew-roster` renders six `crew-badge` children: its row says *6 children*, *incl. children*
  **3.44**, and its View is 3.02 ms of a 3.21 ms Render; each badge has its own total, 0.39 to
  0.56 ms. Details on a parent adds *Render and the total include the children's lifecycles*,
  and lists **Children · 6 · inside its total**.
- **Rows are never added together.** A parent's total already contains its children's, so a
  column sum counts them twice. The panel prints no column total.
- **The request duration is the only request-wide total** — the summary line's *request 21.49 ms*.
- **Time and memory are inclusive; queries are exclusive.** A parent's time contains its children's,
  but each query belongs to exactly one component — a badge's queries are in the badge's group in
  the Queries view, not in the roster's. Details' **Queries** section lists only the component's
  own: *1 row · 1 run · 0.02 ms, inside its phases* for `crew-roster`.

## 5. Memory

Two different numbers, never compared:

- The summary line's **peak memory** — the request's peak, `memory_get_peak_usage(true)` when the
  payload is built: process-wide, in allocated chunks (the demo's page load: *2.0 MB*). It is the
  figure PHP's `memory_limit` is checked against.
- A component's **Net memory change** — memory in use at its last boundary minus its first:
  `+109.2 KB` for `ship-log` on the page load. Details spells it out: *change from its first
  boundary to its last, its children included; not a peak.* It includes children, framework work
  and the companion's own bookkeeping in that interval, and it does not see anything allocated
  and freed in between. It is not "the component's memory".

A **negative** change means the component's interval ended with less memory in use than it began
with — something allocated before it was freed during it. It is not an error.

Under a long-running worker (Octane, FrankenPHP worker mode) the process outlives the request:
on PHP 8.2+ the companion resets the peak at the request boundary, so peak memory is this request's;
on PHP 8.1 there is no reset, so the peak is left out rather than shown as the worker's: the
summary line has no *peak memory*, and the companion's note — *the request memory peak is
omitted: a long-running worker on PHP 8.1 cannot reset it per request* — is quoted above the
Performance list and in Diagnostics.

## 6. Debug mode does not change the numbers

The companion measures the same way with `APP_DEBUG` on or off; nothing in the payload reads it.

Livewire has its own profiler, active only in debug mode. For anyone comparing: the companion's
Render agrees with Livewire's `render` span, Actions with its `call` spans, and Hydrate + Updates
together with its `hydrate` span (Livewire times restoring and property updates as one). Mount
starts before the component's own `boot()` and `mount()`, so their work is in it. Dehydrate
matches Livewire's span on an update; on a page load it runs on until the snapshot is written into
the HTML, which Livewire's span does not include.

## 7. Outside the measurement

- **Middleware and routing**, the controller, the layout, the session: in the request duration, in
  no component. On the demo's page load the session write alone — 8.24 ms, the withheld `insert
  into "sessions"` row under Outside components in the Queries view — is in the request's
  21.49 ms and in no component's total.
- **Anything that runs after the response is built**: terminable middleware, `defer()`.
- **Queued work**: a dispatched job shows under Effects, but its run is another process.

## 8. Queries and Performance together: the voyage board

The demo's `voyage-board` lists voyages with their ship's name:

```php
public function render()
{
    $voyages = Voyage::query()
        ->when($this->port !== '', fn ($query) => $query->where('port', $this->port))
        ->orderBy('ref')
        ->get();

    return view('livewire.voyage-board', ['voyages' => $voyages]);
}
```

```blade
@foreach ($voyages as $voyage)
    <li>{{ $voyage->ref }} — {{ $voyage->ship->name }} ({{ $voyage->port }})</li>
@endforeach
```

**Find.** In the Performance tab, `voyage-board` is the second-largest total on the page, and
Details shows where: Render **86%**, and most of it View — 0.98 ms of a 1.29 ms Render (medians).
The time is in the template.

**Read.** Details' **Queries** section lists the component's rows, slowest first; the first is
`select * from "ships" where "ships"."id" = ? limit 1` — *12× · 0.13 ms*. Click it and the
Queries tab selects the row: *N+1 suspected — same query, 6 different values (threshold 5)*,
phase **render**, origin `resources/views/livewire/voyage-board.blade.php` with no line — the
Blade file. Its Details relate the two views: *12 runs · 0.13 ms in total, counted inside
voyage-board's 1.62 ms total.*

The query time understates the cost. Twelve executions take 0.13 ms of SQL, but View is about
1 ms: each lazy load also builds a model and resolves the relation, and none of that is query
time.

**Fix.** Load the ships with the voyages, in `render()`:

```php
$voyages = Voyage::query()->with('ship')
```

**Confirm.** Reload the page. Medians of five page loads each:

| voyage-board | Before | After |
|---|---|---|
| Render | 1.29 | 0.72 |
| View inside Render | 0.98 | 0.11 |
| Render minus View | 0.31 | 0.61 |
| Total | 1.47 | 0.90 |
| ships query | 12 runs, 6 values, phase render, the Blade file | 1 run, phase render, `VoyageBoard.php:21` |

View fell by nearly 0.9 ms; Render minus View *rose*, because the ships query now runs in
`render()` — the work moved out of the template, and there is far less of it. The query row moved
with it: one execution, `where "ships"."id" in (1, 2, 3, 4, 5, 6)`, origin line 21. The page's
summary went from *33 queries* to *22*.
