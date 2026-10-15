"""Package only the plugin directory; no fixtures, credentials or autonomous legacy script."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib
import re

root = Path(__file__).resolve().parents[1]
source = root / 'simple-image-optimizer'
destination = root / 'dist'
destination.mkdir(exist_ok=True)
version = re.search(r'^\s*\* Version:\s*(\S+)', (source / 'simple-image-optimizer.php').read_text(encoding='utf-8'), re.M).group(1)
archive = destination / f'simple-image-optimizer-{version}.zip'
with ZipFile(archive, 'w', compression=ZIP_DEFLATED) as output:
    for file in sorted(source.rglob('*')):
        if file.is_file():
            output.write(file, file.relative_to(root).as_posix())
with ZipFile(archive) as output:
    assert output.testzip() is None
    assert 'simple-image-optimizer/simple-image-optimizer.php' in output.namelist()
    assert 'simple-image-optimizer/uninstall.php' in output.namelist()
    assert all(name.startswith('simple-image-optimizer/') for name in output.namelist())
    assert not any('.dev' in name or 'resize-wordpress-images.php' in name for name in output.namelist())
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
(destination / (archive.name + '.sha256')).write_text(f'{digest}  {archive.name}\n', encoding='ascii')
print(f'{archive}\n{archive.stat().st_size} bytes\nSHA-256 {digest}')
