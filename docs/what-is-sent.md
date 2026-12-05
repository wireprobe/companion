# What is sent, and what is not

Part of the [Wireprobe companion](../README.md) documentation.

Read this page before enabling the package anywhere but your own machine.
**[The gate](gate.md) decides who receives the payload, and nearly everything the request did
is sent to whoever it admits.** Nothing below is a filter that makes the payload safe to show
to a visitor. What keeps it from visitors is the gate.

## Where it goes

The package adds its payload to the response, in one of two places:

- In a **Livewire update**, as a `__wireprobe` key at the end of the JSON response.
- In a **full page load**, as a `<script type="application/json" data-wireprobe>` block before
  `</body>`.

Both are part of the response to the browser that made the request. The package opens no
connection, exposes no route, and writes nothing to disk, the database, the cache or the log.

It is never added to a response a shared cache may store (`Cache-Control: public` or `s-maxage`,
or a 304), because a CDN would hand one developer's payload to every later visitor. If something
marks the response as cacheable after the payload was added, the package removes the payload
again. It checks twice before the response is sent: as the response leaves the last middleware,
and at Laravel's `RequestHandled` event. The package never changes your cache headers.

## What it carries

- The package's version and the payload contract's version.
- Livewire, Laravel and PHP versions, the environment's name, and whether `APP_DEBUG` is on
  (reported; nothing depends on it).
- The request's duration, query count and time, and peak memory.
- Per component: id, name and parent; timings; net memory change; query rows; validation
  errors; effects.
- A query row: the statement with its values replaced by placeholders, the connection's name,
  counts, times, the phase, the first place in your code that issued it (a project-relative
  path and line), and for each distinct set of values it ran with, **those values** (the
  bindings).
- Notes: anything the package cut, skipped or could not measure, and why.

## What it leaves out

- **The request.** Nothing is recorded from the session, the request's input, its headers, its
  cookies or the signed-in user. The package looks at the request only to decide whether to
  collect (is it a Livewire request, does it ask for JSON), to time it, and to hand the
  signed-in user to your gate. A visitor's input reaches the payload only where your own code
  put it into a query or a validation message.
- **Paths outside the project.** A query's source location is a path inside the project and a
  line. A file outside the project, or a compiled view, gets no location.
- **What an effect contains.** A job, a mail or a notification is listed by its type and class
  name, a job also by its queue. Its payload, its body and its recipient are not sent.
- **Validation input.** A validation error carries the field's key, Laravel's message and the
  rule's name. Rule parameters and the submitted input are not sent. One exception: six rules
  write the *other* field's submitted value into their message (`accepted_if`, `declined_if`,
  `missing_if`, `present_if`, `required_if`, `prohibited_if`), as in "The reason field is
  required when status is cancelled". The message is sent as Laravel wrote it.
- **The framework's own credentials.** The values of queries on the framework's tables for
  sessions, the cache, jobs, password resets, notifications and API tokens, and on the password
  and remember-token columns of your users table, are not sent. The reason is that other
  software reads a developer's page too, such as a session-replay script or an error tracker,
  and these values should not reach it. The query is still listed, and the panel shows it as
  *withheld*. You can add tables of your own to the list in `config/wireprobe.php`.

Counts, times and memory are exact in every case, including a query whose values are withheld
and a payload that was cut to fit.

## What is still exposed

- **Values written into raw SQL.** Queries built with the query builder or Eloquent send their
  values as bindings. A raw statement with values written into its text sends that text. Quoted
  strings are replaced by placeholders when statements are grouped, but numbers are not, and the
  statement as it ran is shown beside the grouped form.
- **What a statement says by itself.** Even with every value removed, SQL names your tables and
  columns, timings describe your application's structure, and source locations name your files.
  That is why, in production, the payload should reach only the developers your gate admits.
  Adding tables to the withheld list would not change it: the statements, their timings and the
  file names are still sent.
- **Other software reading the developer's own page.** A session-replay script, an error tracker
  that captures response bodies, a HAR file attached to a bug report, a tunnel, a screenshot:
  each sees what the page received, the payload included. Apart from the framework credentials
  above, nothing here prevents that, in `local` either.
- **A cache that stores a page anyway.** The package reads the cache headers your application
  sets. It cannot see a header the web server adds after PHP has answered (an nginx `expires`
  or `add_header` rule), or a CDN told to cache a path regardless of its headers. Either can
  store a page sent to a developer the gate admitted, payload included, and serve it to later
  visitors.

## What it cannot see

- **Requests that ask for JSON and are not Livewire updates**, such as a DataTables or API call.
  A payload has nowhere to ride on such a response, so nothing is collected for it.
  `wireprobe:status` says so each time it runs.
- **Work at the very end of the request.** The companion stops measuring when it hands its
  results to the response. What the request does after that is in none of the figures:
  - On a page load: terminating middleware and work dispatched after the response.
  - On a Livewire update: the same, and the middleware that runs after Livewire has built its
    response, which includes the session save.
