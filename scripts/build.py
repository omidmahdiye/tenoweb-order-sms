"""Build an installable plugin ZIP from an explicit runtime allowlist."""
from pathlib import Path
import re, zipfile
root = Path(__file__).resolve().parents[1]
slug = 'tenoweb-order-sms'
version = re.search(r"Version:\s*([^\s]+)", (root / (slug + '.php')).read_text(encoding='utf-8')).group(1)
out = root / 'dist' / f'{slug}-{version}.zip'
out.parent.mkdir(exist_ok=True)
files = [root / name for name in [slug + '.php', 'uninstall.php', 'readme.txt', 'LICENSE']]
for directory in ['includes', 'assets', 'templates', 'languages']:
    if (root / directory).exists(): files.extend(p for p in (root / directory).rglob('*') if p.is_file())
with zipfile.ZipFile(out, 'w', compression=zipfile.ZIP_DEFLATED) as archive:
    for path in sorted(files): archive.write(path, str(Path(slug) / path.relative_to(root)))
print(out)
