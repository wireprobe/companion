# Security

## Reporting a vulnerability

Report it privately, through GitHub's private vulnerability reporting: on this repository's
**Security** tab, choose **Report a vulnerability**
([direct link](https://github.com/wireprobe/companion/security/advisories/new)).

Please do not open a public issue for a security problem, and do not include data from a real
application in a report.

You will get an answer in the advisory itself. There is no other channel and no bounty.

## Supported versions

The latest release is the supported one. A fix is released as a new version; older versions are
not patched.

## What counts

The package adds data about a request to the response of that request. The application's
`viewWireprobe` gate decides who receives it. Things worth reporting include:

- the payload reaching a request the gate does not admit, or being sent outside `local` when no
  gate is defined;
- a value the package says it withholds appearing in a payload: a session id, a queued job's
  payload, a password-reset token, a remember token or a password;
- the payload being added to a response a shared cache may store;
- an absolute path, or a path outside the project, in a source location;
- anything from the session, the request's input, its headers or its cookies being recorded,
  other than what the application's own code put into a query or a validation message;
- a request failing, or a response being damaged, because of the package.

## What does not

What the gate admits is sent on purpose. A developer the gate admits sees statements, bound
values, file paths and class names from the application: that is the package working, and the
README's [What is sent, and what is not](README.md#what-is-sent-and-what-is-not) says so. A gate
that admits more people than its author meant is a matter for that application.

A vulnerability in the browser extension is reported in
[its own repository](https://github.com/wireprobe/wireprobe/security/advisories/new).
