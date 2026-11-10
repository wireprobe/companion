# Reading the Queries view

> **Draft — checked against the rendered panel (M6.3, 2026-11-04).** Every label, column and
> threshold below is what the panel shows. The numbers are real payloads from the demo app's
> `/harbor` page (Livewire 3.8.11, companion `8557c7c`, SQLite), re-captured for this draft;
> timings are the median of five runs unless a single payload is quoted. M6.4 corrects this
> draft against field apps before it is published.

The guide is task-shaped: **find the problem, read the row, apply the fix, confirm in the next
request.**

## Where the view is

Open the Wireprobe panel in DevTools and choose **Server**. The list on the left has one row per
response the companion annotated on this page — the **page load** first, then each Livewire
update and each `wire:navigate` visit (a **navigation** row: the visit fetched a whole page),
newest at the top. Each row starts with an icon and the word for its kind, then what it carried: an
update's component, or the number of components on a page load or a navigation. A ⚠ in the
**Queries** column (the payload's query count) marks a payload with an N+1 label in it. The detail follows the newest payload until you pick one; a
pick is **Pinned**, and **Jump to newest** goes back to following.

An update's row ends with an arrow, **Open request**, and the detail's summary line carries the
same link: it switches to the **Requests** tab with the request that payload rode selected. A page
load or a navigation has no request, so no link. Once the Requests tab has let an old request go,
the summary says *request no longer in the list* instead.

The detail opens with a summary line — `request 21.49 ms · peak memory 2.0 MB · 33 queries in
9.14 ms · 20 duplicates · 11 components` for the demo's page load — and three tabs, **Queries**,
**Performance** and **Effects**. This guide is about the first one.

The Queries tab is a list on the left and **Details** on the right (below the list when the
panel is narrow). A click selects a row and Details shows it; with a row focused, the arrow
keys move the selection (Page Up/Down, Home and End too). **Sort** orders rows by **Time**
(total time, the default), **Count** or **Order** (when each shape first ran).

Inside each request, the **Requests** tab's **Server** sub-tab shows a summary of these queries
— the count, the time, the labels that fired, the rows withheld — with **Open in Server**, which
brings you here with that request's payload selected. The full list is read here only.

## 1. Shapes and variants

A row is a statement **shape**: its SQL, with the contents of quoted strings blanked to `'?'` —
the header says so: *grouped by SQL text with quoted strings blanked*. Values passed as bindings
are already `?` in the SQL Laravel sends, so every execution of
`select * from "ships" where "ships"."id" = ? limit 1` is one row, whatever the id.

Under each row, in Details, are its **variants**: one per distinct statement-plus-bindings, each
with its own **Count** and **Time**, listed under **Variants · bindings**. A variant that ran
more than once carries a chip, *identical query ran 2×*.

The row's columns:

| Column | What it is |
|---|---|
| **Count** | executions of the shape |
| **Distinct** | how many different variants ran |
| **Mean** | total time ÷ count, in ms |
| **Slowest** | the slowest single execution, in ms |
| **First seen · phase · origin** | where and when the *first* execution ran (sections 4–6) |

`Count` and `Distinct` together are the first thing to read:

- `Count 3, Distinct 1` — one identical query, three times. The demo's `ship-log` reads a setting
  three times in `mount()`:

  ```json
  { "sql": "select \"value\" from \"harbor_settings\" where \"key\" = ? limit 1",
    "count": 3, "distinct": 1, "time_ms": 0.09, "max_ms": 0.05, "first_seq": 1, "phase": "mount",
    "origin": { "file": "app/Livewire/ShipLog.php", "line": 29 },
    "variants": [ { "bindings": ["tide"], "count": 3 } ] }
  ```

- `Count 12, Distinct 6` — six values, each loaded twice. The demo's `voyage-board` lazy-loads
  each voyage's ship in its template:

  ```json
  { "sql": "select * from \"ships\" where \"ships\".\"id\" = ? limit 1",
    "count": 12, "distinct": 6, "time_ms": 0.13, "max_ms": 0.02, "first_seq": 5, "phase": "render",
    "origin": { "file": "resources/views/livewire/voyage-board.blade.php" },
    "variants": [ { "bindings": [1], "count": 2 }, { "bindings": [2], "count": 2 }, "… four more" ] }
  ```

**Samples.** When a statement had quoted strings, the shape has lost them — `strftime('?',
"month")` — so each variant also carries a **sample**: one execution's statement as it ran,
strings intact (`strftime('%Y-%m-%d', "month")`). It sits indented under its variant in Details.
A statement without quoted strings has no sample; its shape is already exact.

**Caps.** A row lists at most its most-executed variants. Past six, the rest fold into
*… N more variants listed (7 – 12)*, which opens them. When the companion itself cut the list
(at 20 variants), Details says so — from a real capture: *20 of 26 variants listed — list capped
at 20, the most executed kept. Counts and times above stay exact (29 runs, 26 different
values).* `Count`, `Distinct` and the times are counted before any cap, so they
are always exact; only the list of values is shortened.

**Mask values** (top right of the panel) replaces bindings and samples with a mask glyph
everywhere they appear. The SQL shape, counts, times and origins stay. It changes what the panel
draws, nothing else: the payload in the Network tab is unchanged.

## 2. The two labels, and their different fixes

A row carries at most one label, and the label always says why:

| Label | Rule | Shown as |
|---|---|---|
| **N+1 suspected** | a `select` whose `Distinct` is **5 or more** | *N+1 suspected — same query, 6 different values (threshold 5)* |
| **Repeated query** | otherwise, a variant that ran **2 or more** times | *Repeated query — identical query ran 3×*, or *Repeated query — 2 repeated — 2 identical queries each ran more than once* |

They point at different fixes:

- **N+1 suspected** — the same query for many different values, almost always a relation loaded
  one model at a time. Eager-load it: `with()` on the query, `load()` / `loadMissing()` on a
  collection you already have.
- **Repeated query** — the same query *with the same values*, run again. Nothing is missing from
  a relation; the result is just not kept. Hold it: a local variable, a `#[Computed]` property,
  `once()`, or a cache.

A label is a suspicion the payload's own counts support, never a verdict. Five different ids
from a paginated list of five is not a bug; a settings lookup repeated twice may not be worth a
line of code. The thresholds are the panel's, fixed, and the same for every app.

## 3. N+1 across components

Twenty children that each load their own model produce twenty rows of `Count 1` — one per
component — and no row is labelled. The demo's `crew-roster` renders six `crew-badge` children,
and each badge runs `Ship::find($shipId)` in `mount()`: six rows, six components, no label.

**Across components**, the first section of the list, adds them up. It lists every shape that
ran in more than one component, request-wide:

```json
"across": [
  { "sql": "select * from \"ships\" where \"ships\".\"id\" = ? limit 1",
    "count": 18, "distinct": 6, "components": 7, "time_ms": 0.25 },
  { "sql": "select \"value\" from \"harbor_settings\" where \"key\" = ? limit 1",
    "count": 9, "distinct": 2, "components": 7, "time_ms": 0.18 } ]
```

and labels them with the same two rules, plus the component count:

- *N+1 suspected across 7 components — same query, 6 different values (threshold 5)* — the six
  badges' `find()` plus the voyage board's twelve: eighteen runs, six ships.
- *Repeated across 7 components — 9 runs of 2 different values* — the six badges' `flag` lookup
  plus `ship-log`'s three `tide` reads.

Select an entry and Details lists **Ran in · 7 components**, each a link to that component's row.
An entry carries no values of its own — they are in each component's row.

The fix is not `with()` on the child: each child runs its own query, so there is nothing to
eager-load. Load the models once in the parent and pass them down —
`Ship::whereIn('id', $ids)->get()` in `crew-roster`, then `:ship="$ship"` instead of
`:ship-id="$shipId"`. That moves the query count from N to one, and it costs snapshot size: each
child now carries a model in its public state instead of an integer, and the **Requests** tab
shows the difference in every update that touches those children.

The rollup counts executions that ran *inside* a component only. A shape that also ran outside
every component (section 8) shows those runs under **Outside components**, not in the
cross-component count.

**In the field** the shape is the same at a larger scale: a billing page of 27 components, nine
child components each running the same 19 queries — 322 rows, 589 executions, 45 distinct
statements, and **Across components** full at its cap of 20 entries. A page like that is also the
one most likely to pass the payload's size cap; section 10 says what the companion keeps then.

## 4. Reading the phase

**First seen · phase · origin** names the lifecycle phase that was open when the shape *first*
ran, in the Performance tab's words:

- **render** — in `render()` or in the template. With an N+1, it is the template's lazy load.
  `voyage-board`'s ships row: `render`, origin the Blade file.
- **hydrate** — while Livewire restored the component on an update: a model-bound public property,
  re-queried on every update whether the update uses it or not. Keep the id in a public property
  instead (`#[Locked]`, so the browser cannot change it) and load the model in a `#[Computed]`
  property, which queries only on the requests that read it.
  **Except on Livewire 4 with PHP 8.4+:** there Livewire restores the model as a lazy proxy, so
  its query runs where the property is first *used* — usually **render** — and not at all on an
  update that never touches it. The row's phase says which case you are in; the advice follows
  it.
- **updates** — an `updating*` / `updated*` hook, applying the update's property changes.
- **mount** and **actions** — the component's own code: `mount()` on a page load, the called
  method on an update.
- **dehydrate** — a `dehydrate*` hook, after rendering.

Rows outside every component have no phase: the column shows *—*, or *no phase* under **Order**.

## 5. Origin — "first seen at"

The origin is the first execution's file and line, the nearest frame outside `vendor/`, relative
to the app's root: `…/ShipLog.php:29` in the list (cut from the left), `app/Livewire/ShipLog.php:29`
in Details under **First seen**.

- It is the **first** execution's line. A shape run from two places shows only the first.
- A Blade origin may carry no line — `resources/views/livewire/voyage-board.blade.php` — because
  the frame is in the compiled view, not the template you wrote.
- A row may have no origin at all — *no origin recorded* — when no frame outside `vendor/` ran
  it: middleware, the session, a framework job. Every row under Outside components is like this
  on the demo.
- In a layered app the origin is the line that **builds** the query, which is often not the
  component: on a field app whose components call services, actions and traits, most origins were
  `app/Services/…`, `app/Actions/…` and `app/Traits/…`, the component's own file only for what
  `render()` queries itself. To find the caller, read the phase (section 4) and the component's
  group: the row is in the group of the component that was running.
- A Blade origin appears only when the template itself queries — a lazy-loaded relation in a
  `@foreach`. An app whose components prepare everything in `render()` shows none, on Livewire 3
  and 4 alike.

## 6. Execution order

Sort by **Order** and a number appears before the phase: **#n** is the shape's first execution
in the request, counted request-wide across every section. On the demo's page load:

- **#0** — the session read, outside components, before any component;
- **#1** — `ship-log`'s setting, in `mount`;
- **#4**, **#5** — `voyage-board`'s voyages, then its ships, in `render`;
- **#17** — `ship-editor`'s query.

The jump from #5 to #17 is the loop: the ships shape ran twelve times from #5, so #6 to #16 are
its own repeats, not shown as rows. A gap after a row is how a loop looks in this column: the
executions between are that row's.

Details names them: for a row that ran more than once, **Ran at** lists every run —
`#5, #6, #7, …, #16` — so a gap is read off rather than worked out. A very long list is capped
and says so (*first 40 of 120 listed*; the count stays exact). A payload from an older companion
carries no run numbers, and Details says so — *#5 first · the companion did not number the later
11*; one fitted under the size cap says *the later 11 were not listed, to fit the payload under its
size cap*.

## 7. Slowest versus mean

**Mean** is total ÷ count; **Slowest** is the single worst execution. When they are close, every
run costs about the same and the count is the problem. When Slowest is far above Mean, one
execution is the story — a cold cache, a lock, one unlucky value — and the variant list in
Details (each with its own time) shows which.

The demo's `survey` action runs one deliberately slow statement: `Count 1`, **14.47 ms** mean and
slowest, against a request of 19.35 ms. One row, one execution, most of the request.

## 8. Attribution

The list has three sections:

- **Across components** (section 3).
- **By component** — one group per component, in the order they appeared, each with its name,
  short id and row count; a component that ran nothing says *ran no queries*. A child's queries
  are the child's alone: `crew-roster`'s group holds one row, and each badge's two rows are in
  the badge's own group.
- **Outside components** — *not attributed to a component — ran while no component was running,
  such as in middleware, the controller, the layout or the session.* On the demo: the session
  read (#0) and the session write (#32).

Each section hides and shows from its header. Query counts are **exclusive** — each query is in
exactly one group — while time and memory in the Performance tab are **inclusive** (a parent's
total contains its children's). Select a row and Details shows the Performance of the component
that ran it — its phases stacked one per line, as in the Performance tab — with the row's share
named: *1 run · 0.03 ms in total, counted inside ship-editor's
0.45 ms total.* A row outside components has no component to count it: *Ran outside every
component, so it is in no component's total — its 0.38 ms counts toward the request's 21.49 ms
only.*

## 9. Withheld rows

Some statements carry credentials or tokens in their values, so the companion never sends their
values, and a lock marks the row. Select it and Details gives the reason:

- *withheld by the companion — framework credential table sessions* — the framework's own tables:
  `sessions`, `cache`, `cache_locks`, `jobs`, `failed_jobs`, `job_batches`,
  `password_reset_tokens`, `notifications`, Sanctum's `personal_access_tokens`, Passport's
  `oauth_*` tables, and whatever the app configured those features to use instead.
- *withheld by the companion — framework credential column users.password* — a statement that
  reads or writes the auth provider's password or remember-token column.
- *withheld by application rule — table state_secrets* — a table the app named in
  `config/wireprobe.php` under `withheld_tables`.

A withheld row keeps everything but values: **Count**, **Distinct**, the times and the order are
exact, and **Variants · bindings** says *bindings withheld — framework credential table
sessions*. The SQL text is sent only when it provably carries no literal values; otherwise the
row reads *statement withheld · table api_credentials*, and Details adds why: *The statement text
is withheld too: it contains a literal value, and on a credential table a literal could be the very
value the table holds. Counts and times stay exact.*

A literal can come from Laravel rather than from your code. On a field app, every query on
`notifications` showed as *statement withheld*: the model filters on a JSON column,
`where('data->team_id', …)`, and on MySQL Laravel writes that as `json_extract(data,
'$."team_id"')` — the JSON path is a quoted string in the SQL. The scanner cannot tell a JSON
path from a quoted secret, so on a credential table it withholds the statement. Queries on the same
table without a literal keep their SQL.

Laravel's rate limiter reads and writes the `cache` table, so a component that calls
`RateLimiter::hit()` shows withheld `cache` rows in its own group, at the line that calls it.

Every page using the database session driver shows two such rows outside components:

```json
{ "sql": "select * from \"sessions\" where \"id\" = ? limit 1",
  "count": 2, "distinct": 1, "withheld": "credentials", "table": "sessions" }
```

`Count 2` is the framework itself: the handler reads the session at the start of the request and
again before writing it.

## 10. What the view does not catch

- **Numbers written into the SQL.** Blanking covers quoted strings only. The demo's `audit` action
  runs `DB::select("select * from ships where id = {$id}")` in a loop: six rows,
  `select * from ships where id = 1` to `… id = 6`, each `Count 1`, no label. A run of
  near-identical rows with consecutive **#n** is how this looks. Laravel does it too: an
  eager load of integer keys is written `where "ships"."id" in (1, 2, 3, 4, 5, 6)`, so the same
  eager load for a different page of ids is a different row.
- **What runs after the response is built.** A page load's payload is added to the HTML as the
  response leaves the app; anything later — terminable middleware, `defer()`, queued work —
  is not in it. An update's horizon is earlier: its payload is built when Livewire builds the
  update response, so the middleware that unwinds after it — the session save every request
  has — never appears in an update, while the page load shows the same write as the withheld
  `insert into "sessions"` row.
- **Values past the variants cap.** Counts stay exact (section 1); the list of values does not.
- **Bindings past 40 in one statement.** A `whereIn` with 117 ids keeps the first 40; the variant
  shows *[bindings cut by the companion]* and the payload notes *some values were shortened to fit
  the payload*. A string binding is cut at 384 characters the same way.
- **Requests that ask for JSON** and are not Livewire updates — DataTables, API calls. No payload
  can ride on their response, so the companion does not collect for them; their queries appear
  nowhere.
- **Lists past their caps.** The companion sends at most 80 rows per component, 80 components
  and 20 cross-component entries, keeping the largest; a cut list says *80 rows listed* with a
  ⚠ *truncated* mark on the group, *80 components listed* in the Performance tab, or *List
  capped at 20* above the cross-component entries, and quotes the companion's note.
- **Detail past the payload's size cap (96 KiB).** The companion sheds detail in steps until the
  payload fits: one variant per row, then no variants, then the **slowest 10, 5, 3, then 1** query
  rows per component, and only after that no rows. Each step it took is a note — *the payload was
  fitted under its size cap: the slowest five query rows per component*. Counts, times and the
  cross-component rollup stay exact: the billing page in section 3 kept up to five rows per
  component and all 20 cross-component entries, in 72 KB.

## 11. Worked example: count cargo

The demo's `ship-log` counts cargo by walking every ship's voyages:

```php
public function countCargo(): void
{
    $this->cargo = 0;
    foreach (Ship::all() as $ship) {
        $this->cargo += $ship->voyages->count();
    }
}
```

**Find.** Click **count cargo** on `/harbor`. A new **update** row for `ship-log` appears at the
top of the Server list with ⚠ and **8** in its **Queries** column; the summary reads *8 queries*.

**Read.** Under By component, `ship-log` has two rows:

| SQL | Count | Distinct | Mean | Slowest | First seen · phase · origin |
|---|---|---|---|---|---|
| `select * from "voyages" where "voyages"."ship_id" = ? and "voyages"."ship_id" is not null` | 6 | 6 | 0.01 | 0.03 | actions · `…/ShipLog.php:38` |
| `select * from "ships"` | 1 | 1 | 0.05 | 0.05 | actions · `…/ShipLog.php:37` |

The voyages row: *N+1 suspected — same query, 6 different values (threshold 5)*. Phase
**actions** — the called method, not the template. Origin line 38 — the `$ship->voyages` inside
the loop. **#1** ships, then **#2** voyages: one query, then one per ship.

**Fix.** Eager-load the relation where the ships are fetched:

```php
foreach (Ship::with('voyages')->get() as $ship) {
```

**Confirm.** Click **count cargo** again:

| SQL | Count | Distinct | First seen · phase · origin |
|---|---|---|---|
| `select * from "ships"` | 1 | 1 | actions · `…/ShipLog.php:37` |
| `select * from "voyages" where "voyages"."ship_id" in (1, 2, 3, 4, 5, 6)` | 1 | 1 | actions · `…/ShipLog.php:37` |

No label; both queries now come from line 37. The update's summary drops from *8 queries* to
*3 queries* (the third is the session read, outside components), and in the Performance tab
`ship-log`'s **Actions** phase drops from a median 1.16 ms to 0.93 ms over five runs each. Six
ships on SQLite is a small table; the count is what scales — the N+1 is one query per ship,
the fix is two queries whatever the number of ships.
