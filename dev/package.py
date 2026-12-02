from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib
import re
base = Path('aienglishlesson')
version = re.search(r"\$plugin->release\s*=\s*'([^']+)'", (base / 'version.php').read_text(encoding='utf-8'))
if not version:
    raise RuntimeError('Plugin release not found in version.php')
target = Path(f'dist/mod_aienglishlesson-{version.group(1)}.zip')
target.parent.mkdir(exist_ok=True)
with ZipFile(target, 'w', ZIP_DEFLATED) as z:
    for p in sorted(base.rglob('*')):
        if p.is_file():
            z.write(p, p.as_posix())
with ZipFile(target) as z:
    assert z.testzip() is None
    assert 'aienglishlesson/version.php' in z.namelist()
    assert all(n.startswith('aienglishlesson/') for n in z.namelist())
    assert not any(n.endswith('/') for n in z.namelist())
print(str(target), hashlib.sha256(target.read_bytes()).hexdigest())
