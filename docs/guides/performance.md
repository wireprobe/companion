# Reading the Performance view

This guide helps you read and understand the Performance view in the Wireprobe panel's Server
tab. A number read wrongly is worse than no number, so it spends as much time on what each
figure does not mean.

Every label and definition below is what the panel shows and what the collector measures. The
numbers come from the demo application in the extension's repository (`demo/livewire-v4`, its
`/harbor` page: Livewire 4.4.9, Laravel 13, PHP 8.3, SQLite). A figure quoted alone is one
payload; a median is of five runs. Yours will differ.

## Running the demo

To follow along, run the demo with the companion installed in it. You need Docker, Node.js, pnpm
and Python 3.

```bash
git clone https://github.com/wireprobe/wireprobe
git clone https://github.com/wireprobe/companion
cd wireprobe
scripts/bootstrap.sh                             # once: images, dependencies, database
scripts/demo up v4                               # the demo, on http://localhost:8081
../companion/scripts/demo-overlay . v4 install   # the companion, into the demo
```

Open `http://localhost:8081/harbor` in a browser that has the Wireprobe extension, open DevTools
and choose the **Wireprobe** panel. `scripts/demo down v4` stops the demo.

The demo also comes with Livewire 3: give `v3` in place of `v4`, as in `scripts/demo up v3`, and
open `http://localhost:8080/harbor`. The numbers in the guides are from the Livewire 4 demo.

## Where the view is

In the Wireprobe panel's **Server** tab, pick a payload and choose **Performance**. One row per
component the request touched: its name and short id, a **Phases** bar, **Total (ms)** and **Net
memory change**. **Sort** orders by **Total** (largest first, the default) or **Order** (as the
request met them). Children sit under their parent; a parent's row says *6 children* and folds
them away with its chevron. **Effects**, the jobs, mail and notifications the request
dispatched, are on their own tab beside Performance, its count the number dispatched.

![The Server tab on its Performance view: one row per component with its phases bar, total and net memory change](../images/guides/performance-view.webp)

Click a row (or move with the arrow keys) and its details open under it, or in a **Details**
pane beside the list when the panel is short and wide: who the component is, its phases one per
line, its children and its queries.

The same phases block appears inside each request in the **Requests** tab, on its **Server**
sub-tab: one section per component the request touched, headed by the component and *timing as
the companion measured it*, with its net memory change, its phases and its server effects. The
**Overview** sub-tab gives each component's server line in one row (total, the largest phase,
queries, labels, net memory) with a link to Server:

```
2.12 ms · Actions 1.57 · 9 queries 0.48 ms · 1 N+1 suspected · +224.4 KB
```

## 1. The phases

| Phase | Starts | Contains |
|---|---|---|
| **Mount** | before the component's `boot()` / `mount()`, on its first render only | the component's own `boot`, `mount`, `booted` and Livewire's mount hooks |
| **Hydrate** | when Livewire starts restoring it, on every update | restoring public properties from the snapshot (model queries included) and the hydrate hooks |
| **Updates** | after Hydrate | applying the update's property changes: your `updating*` / `updated*` hooks |
| **Actions** | after Updates | the called methods, in practice the methods themselves |
| **Render** | after the last of the above | the component's `render()` method and the view, including every child mounted from the template |
| **Dehydrate** | after Render | the dehydrate hooks and the snapshot; on a page load also writing the snapshot into the HTML |

A component has Mount or Hydrate, never both: Mount on the request that first renders it,
Hydrate on every update after. Its details say which: *mounted in this request* or *restored
from its snapshot in this request*. The phases are measured boundary to boundary, each starting
where the previous one ended, so **they add up to the component's total**. The legend above the
list says so: *Phases are measured boundary to boundary and add up to the total; View is
measured directly and sits inside Render.* A phase that did not happen is absent, not zero: an
update with no property change has no Updates.

The details list them with their share of the total. The demo's `voyage-board` on a page load
(one payload):

```
Mount                               0.09    3%
Render  · 13 queries 0.37 ms        2.32   84%
  View  inside Render               1.94
Dehydrate                           0.35   13%
Total                               2.76   ms
```

![voyage-board's details on the page load: Mount, Render with View inside it, Dehydrate, the total, and its queries](../images/guides/performance-phases.webp)

and `ship-log` on a **count cargo** update: Hydrate instead of Mount, Actions for the method,
no Updates because no property changed:

![ship-log's details on the count cargo update: Hydrate, Actions, Render with View inside it, Dehydrate](../images/guides/performance-update.webp)

The two-decimal numbers the panel prints can be off by 0.01 from their sum; the payload's own
values add up.

## 2. View inside Render

**View** is the time spent rendering the component's Blade view: Livewire's own view render,
measured as a span inside **Render**. It is not a sixth phase and is never added. In the bar it
is the hatched part of Render, and in the phases list it is indented under Render, *View inside
Render*.

**Render minus View** is the time spent in the component's own `render()` method before the
view: building queries, preparing data. For `voyage-board` above: Render 2.32, View 1.94, so
0.38 ms in `render()` and 1.94 ms in the template.

## 3. A slow phase points at code

- **Hydrate** → model-bound public properties, re-queried on every update. Keep the id in a
  public property (`#[Locked]`, so the browser cannot change it) and load the model in
  a `#[Computed]` property, which queries only on the requests that read it. On Livewire 4 with
  PHP 8.4 or newer the model is restored lazily, so its query moves to the phase that first uses
  the property: Hydrate gets shorter, and that phase pays instead.
- **Updates** → your `updating*` / `updated*` hooks.
- **Actions** → the method itself. The demo's `survey` action: Actions **18.91 ms** of a
  19.45 ms total, one slow query.
- **Render minus View** → queries and work in `render()`.
- **View** → the template: lazy-loaded relations, heavy Blade, many child components.
- **Dehydrate** → large public state, serialized into the snapshot every time. It is also what
  the Requests tab's payload-size warnings point at.

The Queries view says which: every query row names the phase it first ran in, in these same
words (*mount*, *hydrate*, *updates*, *actions*, *render*, *dehydrate*), and the file and line.

**How much of a phase was queries.** Each phase line says how many queries ran in it and how
long they took, beside the phase's own time: *Render · 13 queries 0.37 ms* beside 2.32 for
`voyage-board` above. The footnote under the phases names the rule: *Query time sits under the
phase each query first ran in, all its runs counted there.* The payload records the phase of a
query's first run, so a query that ran again in a later phase counts in full under its first. On
a parent, the query time is the component's own; its children's are in theirs.

**A large phase with little query time is your PHP.** On a real application, a matching page
spent 414 ms of a 482 ms load in Mount, with its 14 queries taking about 2 ms of it: *Mount ·
14 queries 2.01 ms* beside 382.35. The time was the component comparing 549 records in memory,
with collection lookups and Eloquent attribute reads in a loop. The panel stops at the phase;
the next tool is a profiler (xhprof, SPX), which names the function.

## 4. Totals

- **A parent's total includes its children's.** A child mounted from the parent's template runs
  inside the parent's Render, and inside its View. The demo's `crew-roster` renders six
  `crew-badge` children: its row says *6 children* and *incl. children* **3.82**, and its View
  is 3.36 ms of a 3.58 ms Render; each badge has its own total, 0.47 to 0.63 ms. A parent's
  footnote adds *Render and the total include the children's lifecycles*, and its details list
  **Children · 6 · inside its total**, each a link to that child's row.

  ![crew-roster's details: its phases, its six children inside its total, and its own query](../images/guides/performance-parent.webp)

- **Rows are never added together.** A parent's total already contains its children's, so a
  column sum counts them twice. The panel prints no column total.
- **The request's time is the only request-wide total**: the **Request** figure at the top of
  the payload, 14.42 ms here.
- **Time and memory are inclusive; queries are exclusive.** A parent's time contains its
  children's, but each query belongs to exactly one component: a badge's queries are in the
  badge's group in the Queries view, not in the roster's. The details' **Queries** section lists
  only the component's own: *1 row · 1 run · 0.03 ms, inside its phases* for `crew-roster`.
  Click a query there and the Queries tab opens with that row selected.

## 5. Memory

Two different numbers, never compared:

- The **Peak memory** figure at the top of the payload: the request's peak,
  `memory_get_peak_usage(true)` when the payload is built. It is process-wide and counted in
  allocated chunks (the demo's page load: *2.0 MB*). It is the figure PHP's `memory_limit` is
  checked against.
- A component's **Net memory change**: memory in use at its last boundary minus its first,
  `+137.1 KB` for `ship-log` on the page load. Its details spell it out: *change from its first
  boundary to its last; not a peak*, with *its children included* on a parent. It includes
  children, framework work and the companion's own bookkeeping in that interval, and it does not
  see anything allocated and freed in between. It is not "the component's memory".

A **negative** change means the component's interval ended with less memory in use than it began
with: something allocated before it was freed during it. It is not an error.

Under a long-running worker (Octane, FrankenPHP worker mode) the process outlives the request.
On PHP 8.2 or newer the companion resets the peak at the request boundary, so the peak is this
request's. On PHP 8.1 there is no reset, so the peak is left out rather than shown as the
worker's: there is no Peak memory figure, and the companion's note, *the request memory peak is
omitted: a long-running worker on PHP 8.1 cannot reset it per request*, is quoted above the
Performance list and in Diagnostics.

## 6. Debug mode does not change the numbers

The companion measures the same way with `APP_DEBUG` on or off; nothing in the payload depends
on it. Checked on a real application, the same pages twenty times each way: the payloads were
identical apart from the reported debug flag itself, and the timings agreed except **Dehydrate,
which was faster with debug off** (0.27 ms against 1.3–2.3 ms on one page). That difference is
Livewire's: it does extra work in that phase in debug mode, and the numbers show it as it is.

Livewire has its own profiler, active only in debug mode. For anyone comparing: the companion's
Render agrees with Livewire's `render` span, Actions with its `call` spans, and Hydrate +
Updates together with its `hydrate` span (Livewire times restoring and property updates as one).
Mount starts before the component's own `boot()` and `mount()`, so their work is in it.
Dehydrate matches Livewire's span on an update; on a page load it runs on until the snapshot is
written into the HTML, which Livewire's span does not include.

## 7. Outside the measurement

- **Middleware and routing**, the controller, the layout, the session: in the request's time, in
  no component. On the demo's page load the session read, 0.27 ms, the withheld
  `select * from "sessions"` row under Outside components in the Queries view, is in the
  request's 14.42 ms and in no component's total.
- **Work at the very end of the request**, after the companion has stopped measuring:
  terminating middleware, `defer()`.
- **Queued work**: a dispatched job shows under Effects, but its run is another process.
- **Requests that ask for JSON** and are not Livewire updates, such as a DataTables call or an
  API endpoint: no payload can ride on their response, so the companion does not collect for
  them at all. `wireprobe:status` says so.

## 8. What the companion costs

Measuring has a cost, and it grows with the queries a request runs, most with how many distinct
statements they include: each distinct statement is scanned once (to find framework credential
tables), and each query gets a backtrace for its origin. On ordinary pages and Livewire updates
it is small; on query-heavy pages it is noticeable. Measured on real applications (a desktop
Ryzen 9 9900X, PHP 8.2–8.5): ordinary pages and updates +0.3 to +1.8 ms, 0–3 % of the request's
server time; pages of 50–80 queries with 40+ distinct statements +2.8 to +3.9 ms, 5–6 %. A
slower machine or an older PHP raises the milliseconds; the share moves less.

To see it on your own application, load the same page with `WIREPROBE_ENABLED=false` and
compare. Part of it lands inside the phases: a query is recorded while its phase is open, so a
component that runs many queries carries a little of the companion's cost in its own numbers.

## 9. Queries and Performance together: the voyage board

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

In the Performance tab, `voyage-board` is the second-largest total on the page, and
its details show where: Render **84%**, and most of it View, 1.29 ms of a 1.67 ms Render
(medians). The time is in the template.

The details' **Queries** section lists the component's rows: *2 rows · 13 runs ·
0.37 ms, inside its phases*. The first is `select * from "ships" where "ships"."id" = ? limit 1`,
*12× · 0.32 ms*. Click it and the Queries tab selects the row: *N+1 suspected — same query, 6
different values (threshold 5)*, first seen **render**, origin
`resources/views/livewire/voyage-board.blade.php` with no line: the Blade file. Its **Component
timing** relates the two views: *12 runs · 0.32 ms in total, counted inside voyage-board's
2.76 ms total.*

The query time understates the cost. Twelve executions take 0.32 ms of SQL, but View is about
1.3 ms: each lazy load also builds a model and resolves the relation, and none of that is query
time.

Load the ships with the voyages, in `render()`:

```php
$voyages = Voyage::query()->with('ship')
```

Reload the page. Medians of five page loads each:

| voyage-board | Before | After |
|---|---|---|
| Render | 1.67 | 0.89 |
| View inside Render | 1.29 | 0.14 |
| Render minus View | 0.38 | 0.75 |
| Total | 1.98 | 1.18 |
| ships query | 12 runs, 6 values, first seen render, the Blade file | 1 run, first seen render, `app/Livewire/VoyageBoard.php:40` |

![voyage-board's details after the fix: View is a small part of Render, and two queries ran once each](../images/guides/performance-after.webp)

View fell by about 1.1 ms; Render minus View *rose*, because the ships query now runs in
`render()`: the work moved out of the template, and there is far less of it. The query row moved
with it: one execution, `where "ships"."id" in (1, 2, 3, 4, 5, 6)`, its origin now the line in
`render()` that fetches the voyages. The page's **Queries** figure went from 32 to 21.
