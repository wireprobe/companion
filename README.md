# wireprobe/companion

The server-side companion for the Wireprobe browser extension. Free and open source, under the
[MIT licence](LICENSE).

See `AGENTS.md` for the constraints and the commands. The host has no PHP; everything runs through
`scripts/` in Docker:

```bash
scripts/check            # install, Pint, PHPStan, Pest on PHP 8.3
scripts/check 8.1        # the same on another PHP version
```
