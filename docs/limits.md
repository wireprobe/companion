# Limits

Part of the [Wireprobe companion](../README.md) documentation.

**Cost.** The package adds time to every request it measures. Measured on real applications
(desktop Ryzen 9 9900X, PHP 8.2 to 8.5):

| Request | Added time | Share of the request's server time |
|---|---|---|
| An ordinary page or Livewire update | 0.3 to 1.8 ms | 0 to 3 % |
| A page of 50 to 80 queries, 40 or more of them distinct | 2.8 to 3.9 ms | 5 to 6 % |

The cost grows with the number of queries, and most with the number of distinct statements. Each
distinct statement is scanned once for the framework's credential tables, and each query gets a
backtrace to find where it came from.

A slower machine or an older PHP raises the milliseconds. The share changes less. To see the cost
on your own application, load the same page with `WIREPROBE_ENABLED=false` and compare.

**Size.** A payload is at most 96 KiB. A larger one is cut in steps until it fits, starting with
the detail you would miss least:

1. The run numbers of each query row.
2. The value sets of each query row.
3. All query rows but the slowest 10 per component, then 5, then 3, then 1.
4. The query rows that are left.
5. Validation errors and effects.
6. The component list.

A note in the payload says which step it reached. The request's own counts and timings are exact
at every step.

**Caps.** Every list has a cap, and a cap that fires marks what it cut and adds a note. Counts
stay exact whatever was cut.

| | Cap |
|---|---|
| Components per request | 80 |
| Query rows per component, and for the request | 80 |
| Statements listed across components | 20 |
| Distinct value sets listed per query row | 20 |
| Values listed per set | 40 |
| Run numbers listed per query row | 40 |
| Characters of one string value | 384 |
| Characters of a statement | 3,072 |
| Validation errors per component | 40 |
| Effects per component | 40 |

A list of bound values longer than 40, such as a large `whereIn`, is cut and marked.

**Long-running workers on PHP 8.1.** Under Octane on PHP 8.1 the request's peak memory is left
out, with a note: that PHP version cannot reset the peak between requests, so the figure would
be the worker's, not the request's.
