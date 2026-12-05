# Reading the Queries view

This guide helps you read and understand the Queries view in the Wireprobe panel's Server tab.

Every label below is what the panel shows. The numbers come from the demo application in the
extension's repository (`demo/livewire-v4`, its `/harbor` page: Livewire 4.4.9, Laravel 13,
PHP 8.3, SQLite). A figure quoted alone is one payload; a median is of five runs. Yours will
differ.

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

Open the Wireprobe panel in DevTools and choose **Server**. The list on the left has one row per
response the companion annotated on this page, newest at the top. In the image below the lower
row is the **page load** and the row above it is a Livewire **update** that came after it. A
`wire:navigate` visit adds a **navigation** row (the visit fetched a whole page).

A row shows what the response carried (an update's component, or the number of components on a
page load or a navigation), the request's duration, an icon and the word for its kind, and its
query count, as in *32 q*. A ⚠ before the count marks a payload with an N+1 label in it.

Until you pick a row, the detail shows the newest payload and moves to each new one as it
arrives: the list's header says *following newest*. Pick a row and the detail stays on it: the
header says **Pinned**. **Jump to newest** goes back to following.

![The Server tab: two payloads in the list, the page load pinned, and its Queries view](../images/guides/queries-view.webp)

An update's row ends with an arrow, and its detail carries an **Open request** link: both switch
to the **Requests** tab with the request that payload rode selected. A page load or a navigation
has no request, so no link. The Requests tab keeps a limited history and drops its oldest
requests first. When the request a payload came with has been dropped, the detail says *request
no longer in the list* instead.

The detail opens with the payload's kind and time, then five figures. For the demo's page load:

| Request | Queries | Query time | Duplicates | Peak memory |
|---|---|---|---|---|
| 14.42 ms | 32 | 1.15 ms | 19 | 2.0 MB |

Under them are three tabs with their counts: **Queries**, **Performance** and **Effects**. On a
narrow panel the three tabs become one drop-down. This guide is about the first one.

The Queries tab is one list. Click a row and its details open under it; on a short, wide panel
(DevTools docked to the bottom) they open in a **Details** pane beside the list instead. With a
row focused, the arrow keys move the selection (Page Up, Page Down, Home and End too). The
control at the top right orders rows by **Time** (total time, the default), **Count** or
**Order** (when each statement first ran).

Inside each request, the **Requests** tab's **Server** sub-tab ends with a summary of these
queries (the count, the time, the labels that fired, the rows withheld) and **Open in Server**,
which brings you here with that request's payload selected. The full list is read here only.

## 1. Statements and variants

A row is a **statement**: its SQL as Laravel prepared it, with `?` where each binding goes, and
with the contents of any quoted strings blanked to `'?'` as well. The line under the tab's
heading says so: *grouped by SQL text with quoted strings blanked*. So every execution of
`select * from "ships" where "ships"."id" = ? limit 1` is one row, whatever the id.

Under the statement, each row has one line of facts:

```
12× · 6 distinct · total 0.32 ms · mean 0.03 · slowest 0.08 ms · first seen render · resources/views/livewire/voyage-board.blade.php
```

| Part | What it is |
|---|---|
| **12×** | executions of the statement |
| **6 distinct** | how many different variants ran |
| **total**, **mean**, **slowest** | total time, total ÷ count, and the slowest single execution |
| **first seen** | the phase and the place of the *first* execution (sections 4 and 5) |

A statement that ran once has one time instead of three: `1× · 1 distinct · 0.05 ms · first seen
render · app/Livewire/VoyageBoard.php:40`.

Select a row and its details have four parts:

- **Statement**: the SQL, whole.
- **Origin and execution details**: the component, the runs, the times, where it was first seen,
  every run's position (section 6) and the connection.
- **Bindings and samples**: the row's **variants**, one per distinct statement-plus-bindings,
  each with its own **Count** and **Time**. A variant that ran more than once carries a chip,
  *identical query ran 2×*.
- **Component timing**: the phases of the component that ran it (section 8).

![A query row selected: its line of facts, its label, and its details with six variants under Bindings and samples](../images/guides/queries-row.webp)

On a row with a label, Bindings and samples starts open, because the values are what the label
is about; everything else starts closed. In the Details pane beside the list all three start
open. Each stays as you left it while you move from row to row.

The count and the distinct count together are the first thing to read:

- `3× · 1 distinct`: one identical query, three times. The demo's `ship-log` reads a setting
  three times in `mount()`.
- `12× · 6 distinct`: six values, each loaded twice. The demo's `voyage-board` lazy-loads each
  voyage's ship in its template.

**Samples.** A statement with quoted strings is shown with them blanked: `strftime('?', "month")`.
To show what ran, each of its variants also has a **sample** under it: one execution's statement
with the strings intact, `strftime('%Y-%m-%d', "month")`. A statement without quoted strings has
no sample, because the row already shows it exactly.

**Caps.** Two limits shorten a row's list of variants, and both keep the most executed:

- The panel shows six and folds the rest into *… 6 more variants listed (7 – 12)*, which opens
  them.
- The companion sends at most 20 per row. The row then says *20 of 26 variants listed — list
  capped at 20, the most executed kept. Counts and times above stay exact (29 runs, 26 different
  values).*

Only the list of values is shortened. The count, the distinct count and the times are exact in
both cases.

**Mask values.** The button at the top right of the panel (an eye icon when the panel is narrow)
shows a mask in place of every binding and sample, and the Queries heading says *values masked*.
The SQL, counts, times and origins stay visible. It changes only what the panel draws: the
payload in the Network tab still holds the values.

## 2. The two labels, and their different fixes

A row carries at most one label, and the label always says why:

| Label | Rule | Shown as |
|---|---|---|
| **N+1 suspected** | a `select` with **5 or more** distinct variants | *N+1 suspected — same query, 6 different values (threshold 5)* |
| **Repeated query** | otherwise, a variant that ran **2 or more** times | *Repeated query — identical query ran 3×*, or *Repeated query — 2 repeated — 2 identical queries each ran more than once* |

![Two components' query rows: a Repeated query label on ship-log's row, an N+1 suspected label on voyage-board's](../images/guides/queries-labels.webp)

They point at different fixes:

- **N+1 suspected**: the same query for many different values, almost always a relation loaded
  one model at a time. Eager-load it: `with()` on the query, `load()` / `loadMissing()` on a
  collection you already have.
- **Repeated query**: the same query *with the same values*, run again. Nothing is missing from
  a relation; the result is just not kept. Hold it: a local variable, a `#[Computed]` property,
  `once()`, or a cache.

A label is a suspicion the payload's own counts support, never a verdict. Five different ids
from a paginated list of five is not a bug; a settings lookup repeated twice may not be worth a
line of code. The thresholds are the panel's, fixed, and the same for every application.

## 3. N+1 across components

When each child component loads its own model, every child has one row of `1×` and no row is
labelled. The demo's `crew-roster` renders six `crew-badge` children, and each badge runs
`Ship::find($shipId)` in `mount()`.

**Across components**, the first section of the list, adds them up: it lists every statement
that ran in more than one component. An entry reads `7 components · 18× · 6 distinct · 0.46 ms`
and gets one of the same two labels, with the component count:

- *N+1 suspected across 7 components — same query, 6 different values (threshold 5)*: the six
  badges' `find()` plus the voyage board's twelve.
- *Repeated across 7 components — 9 runs of 2 different values*: the six badges' `flag` lookup
  plus `ship-log`'s three `tide` reads.

![The Across components section: two statements, each with its component count and its label](../images/guides/queries-across.webp)

Select an entry and its details list the components it ran in, each with its own count
(`voyage-board · 12×`, `crew-badge · in crew-roster · 1×`). Click one to go to that component's
row, where the values are.

**The fix** is in the parent, because each child runs its own query and has nothing to
eager-load. Load the models once and pass them down: `Ship::whereIn('id', $ids)->get()` in
`crew-roster`, then `:ship="$ship"` instead of `:ship-id="$shipId"`. The queries drop from N to
one. The cost is a larger snapshot: each child now carries a model in its public state instead
of an integer.

## 4. Reading the phase

**first seen** names the lifecycle phase that was open when the statement *first* ran, in the
Performance tab's words:

- **render**: in `render()` or in the template. With an N+1, it is the template's lazy load.
  `voyage-board`'s ships row: `render`, origin the Blade file.
- **hydrate**: while Livewire restored the component on an update: a model-bound public
  property, re-queried on every update whether the update uses it or not. Keep the id in a
  public property instead (`#[Locked]`, so the browser cannot change it) and load the model in
  a `#[Computed]` property, which queries only on the requests that read it.
  **Except on Livewire 4 with PHP 8.4 or newer:** there Livewire restores the model as a lazy
  proxy, so its query runs where the property is first *used* (usually **render**) and not at
  all on an update that never touches it. The row's phase says which case you are in; the advice
  follows it.
- **updates**: an `updating*` / `updated*` hook, applying the update's property changes.
- **mount** and **actions**: the component's own code. `mount()` on a page load, the called
  method on an update.
- **dehydrate**: a `dehydrate*` hook, after rendering.

Rows outside every component have no phase. Their line ends *no origin recorded*, and under
**Order** it reads *no phase · no origin recorded*.

## 5. Origin: where it was first seen

The origin is the first execution's file and line, the nearest frame outside `vendor/`, relative
to the application's root: `app/Livewire/ShipLog.php:29`. It ends the row's line, and it is in
the details under **First seen**.

![A query row's Origin and execution details: component, runs, time, First seen, Ran at and connection](../images/guides/queries-origin.webp)

- It is the **first** execution's line. A statement run from two places shows only the first.
- A Blade origin carries no line (`resources/views/livewire/voyage-board.blade.php`) because the
  frame is in the compiled view, not the template you wrote.
- A row may have no origin at all, *no origin recorded*, when none of your application's files
  was in the call that ran it: the session's read and write, or the framework's or a package's
  own middleware. Every row under Outside components is like this on the demo.
- A query that a component runs through a service, an action or a trait is still listed under
  that component. Only its origin differs: it is the line that **builds** the query, so it names
  the service's file, not the component's. To find what in the component called it, read the
  phase (section 4).
- A Blade origin appears only when the template itself queries, such as a lazy-loaded relation
  in a `@foreach`. An application whose components prepare everything in `render()` shows none,
  on Livewire 3 and 4 alike.

## 6. Execution order

Sort by **Order** and a number appears in each row's line, before *first seen*: **#n** is the
statement's first execution in the request, counted request-wide across every section. On the
demo's page load:

- **#0**: the session read, outside components, before any component;
- **#1**: `ship-log`'s setting, in `mount`;
- **#4**, **#5**: `voyage-board`'s voyages, then its ships, in `render`;
- **#17**: `ship-editor`'s query.

![The Queries list sorted by Order: each row's line carries its number, #1, #4, #5, #17](../images/guides/queries-order.webp)

The jump from #5 to #17 is the loop: the ships statement ran twelve times, so #6 to #16 are its
repeats. A row's details list every run under **Ran at** (`#5, #6, #7, …, #16`).

## 7. Slowest versus mean

**mean** is total ÷ count; **slowest** is the single worst execution. When they are close, every
run costs about the same and the count is the problem. When slowest is far above mean, one
execution is the story (a cold cache, a lock, one unlucky value), and the variant list, each
variant with its own time, shows which.

The demo's `survey` action runs one deliberately slow statement: `1× · 1 distinct · 18.37 ms`,
in a request of 24.29 ms. One row, one execution, most of the request.

## 8. Attribution

The list has three sections:

- **Across components** (section 3).
- **By component**: one group per component, in the order they appeared, each with its name,
  short id, *queries it ran* and its row count; a component that ran nothing says *ran no
  queries*. A child's queries are the child's alone: `crew-roster`'s group holds one row, and
  each badge's two rows are in the badge's own group.
- **Outside components**: *not attributed to a component — ran while no component was running,
  such as in middleware, the controller, the layout or the session.* On the demo's page load:
  the session read (#0) and the session write (#31).

By component and Outside components fold from their header, and so does each component's
group. Query counts are **exclusive**
(each query is in exactly one group) while time and memory in the Performance tab are
**inclusive** (a parent's total contains its children's). Open **Component timing** on a
selected row and it shows the phases of the component that ran it, one per line as in the
Performance tab, with the row's share named: *12 runs · 0.32 ms in total, counted inside
voyage-board's 2.76 ms total.* A row outside components has no component to count it: *Ran
outside every component, so it is in no component's total — its 0.27 ms counts toward the
request's 14.42 ms only.*

## 9. Withheld rows

Some statements carry credentials or tokens in their values, so the companion never sends their
values, and a lock marks the row. Select it and the details give the reason under the statement:

- *withheld by the companion — framework credential table sessions*: the framework's own tables.
  `sessions`, `cache`, `cache_locks`, `jobs`, `failed_jobs`, `job_batches`,
  `password_reset_tokens`, `notifications`, Sanctum's `personal_access_tokens`, Passport's
  `oauth_*` tables, and whatever the application configured those features to use instead.
- *withheld by the companion — framework credential column users.password*: a statement that
  reads or writes the auth provider's password or remember-token column.
- *withheld by application rule — table state_secrets*: a table the application named in
  `config/wireprobe.php` under `withheld_tables`.

![Outside components: two withheld sessions rows, one selected, its details giving the reason](../images/guides/queries-withheld.webp)

A withheld row keeps its count, distinct count, times and order: only the values are missing. If
the SQL itself contains a literal value, the statement is withheld too (*statement withheld*).

## 10. What the view does not catch

- **Numbers written into the SQL.** Blanking covers quoted strings only. Numbers are left alone
  because many are part of the query, as in `limit 10`. The demo's `audit` action runs
  `DB::select("select * from ships where id = {$id}")` in a loop: six rows,
  `select * from ships where id = 1` to `… id = 6`, each `1×`, no label. A run of near-identical
  rows with consecutive **#n** is how this looks. Laravel does it too: an eager load of integer
  keys is written `where "ships"."id" in (1, 2, 3, 4, 5, 6)`, so the same eager load for a
  different page of ids is a different row.

  ![ship-log's rows after audit ships, sorted by Order: six statements that differ only in the id, #3 to #8](../images/guides/queries-audit.webp)

- **Queries at the very end of the request.** The companion stops recording when it hands its
  results to the response. What runs after that is not listed: terminating middleware,
  `defer()` and queued work. On a Livewire update it stops earlier, before the session is
  saved, so that query is missing too. A page load shows it as the withheld `sessions` row.
- **Requests that ask for JSON** and are not Livewire updates, such as DataTables or API calls.
  No payload can ride on their response, so the companion does not collect for them; their
  queries appear nowhere.
- **Payload limits.** The companion sends at most:
  - 80 components, 80 query rows per component and 20 entries under Across components, keeping
    the largest;
  - 20 variants per row, keeping the most executed;
  - 40 values per variant, and 384 characters of a string value;
  - 40 run numbers per row, under **Ran at**;
  - 3,072 characters of a statement;
  - 96 KiB per payload. A larger one loses detail in steps until it fits: run numbers, then
    variants, then all query rows but the slowest 10, 5, 3 and 1 per component, then the rows
    that are left.

  What is past a limit is not in the payload. The panel marks each cut where it happened, as in
  *80 rows listed* with a ⚠ *truncated* mark. Counts and times stay exact. The whole list is in
  [Limits](../limits.md).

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

Click **count cargo** on `/harbor`. A new **update** row for `ship-log` appears at the
top of the Server list with ⚠ before *9 q*, and the detail's **Queries** figure reads 9.

Under By component, `ship-log` has two rows:

| Statement | Runs | Distinct | First seen |
|---|---|---|---|
| `select * from "voyages" where "voyages"."ship_id" = ? and "voyages"."ship_id" is not null` | 6× | 6 | actions · `app/Livewire/ShipLog.php:38` |
| `select * from "ships"` | 1× | 1 | actions · `app/Livewire/ShipLog.php:37` |

![ship-log's two rows after count cargo: the voyages row with an N+1 suspected label](../images/guides/queries-cargo-before.webp)

The voyages row has the label *N+1 suspected — same query, 6 different values (threshold 5)*.
Its phase is **actions**, so the query ran in the method the button called, not in the template.
Its origin is line 38, the `$ship->voyages` inside the loop. Sorted by **Order**, the ships row
is **#2** and the voyages row **#3**: one query for the ships, then one for each ship.

Eager-load the relation where the ships are fetched:

```php
foreach (Ship::with('voyages')->get() as $ship) {
```

Click **count cargo** again:

| Statement | Runs | Distinct | First seen |
|---|---|---|---|
| `select * from "voyages" where "voyages"."ship_id" in (1, 2, 3, 4, 5, 6)` | 1× | 1 | actions · `app/Livewire/ShipLog.php:37` |
| `select * from "ships"` | 1× | 1 | actions · `app/Livewire/ShipLog.php:37` |

![ship-log's two rows after the fix: one ships query, one voyages query, no label](../images/guides/queries-cargo-after.webp)

No label; both queries now come from line 37. The update's **Queries** figure drops from 9 to 4.
The other two are outside components: the session read, and a read of the `cache` table that
Livewire 4 makes on every update. In the Performance tab `ship-log`'s **Actions** phase drops
from a median 1.61 ms to 1.20 ms over five runs each. Six ships on SQLite is a small table; the
count is what scales. The N+1 is one query per ship; the fix is two queries whatever the number
of ships.
