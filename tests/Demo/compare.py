"""Field-for-field diff of a real demo emission against a golden fixture.

Ids and measurements aside: the payload id, component ids and parent references
(compared as the parent's position), the `companion` version (a path install
reports dev-main), and every measured number — durations, time_ms/max_ms,
timings values, memory values — are compared for presence only. Everything else
is compared exactly, including whether a key is present at all.
Usage: compare.py <fixture.json> <capture.jsonl> <label>; exits 1 on a difference.
"""
import json, sys

MEASURED = {'duration_ms', 'time_ms', 'max_ms', 'peak_allocated_bytes', 'net_bytes'}

def norm(p):
    p = json.loads(json.dumps(p))
    p['id'] = '<id>'
    p['companion'] = '<version>'
    comps = p.get('components', [])
    index = {c.get('id'): i for i, c in enumerate(comps)}
    for c in comps:
        c['id'] = '<id>'
        if 'parent' in c:
            c['parent'] = f'<component {index.get(c["parent"], "?")}>'
    return p

def walk(a, b, path, out):
    if isinstance(a, dict) and isinstance(b, dict):
        for k in list(a) + [k for k in b if k not in a]:
            sub = f'{path}.{k}'
            if k not in b:
                out.append((sub, a[k], '<absent>'))
            elif k not in a:
                out.append((sub, '<absent>', b[k]))
            elif k in MEASURED or path.endswith('.timings'):
                if type(a[k]) != type(b[k]) and not all(isinstance(x, (int, float)) for x in (a[k], b[k])):
                    out.append((sub, a[k], b[k]))
            else:
                walk(a[k], b[k], sub, out)
    elif isinstance(a, list) and isinstance(b, list):
        for i in range(max(len(a), len(b))):
            sub = f'{path}[{i}]'
            if i >= len(b):
                out.append((sub, a[i], '<absent>'))
            elif i >= len(a):
                out.append((sub, '<absent>', b[i]))
            else:
                walk(a[i], b[i], sub, out)
    elif a != b:
        out.append((path, a, b))

fixture = norm(json.load(open(sys.argv[1])))
real = next(json.loads(l)['payload'] for l in open(sys.argv[2]) if json.loads(l)['label'] == sys.argv[3])
out = []
walk(fixture, norm(real), '$', out)
short = lambda v: json.dumps(v)[:140]
for path, f, r in out:
    print(f'{path}\n    fixture: {short(f)}\n    real:    {short(r)}')
print(f'-- {sys.argv[3]}: {len(out)} difference(s)')
sys.exit(1 if out else 0)
