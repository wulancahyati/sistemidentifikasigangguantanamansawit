"""Separate opt-in dummy training. Never reads research data or evaluates metrics."""
import argparse, tempfile
from pathlib import Path
import numpy as np
from PIL import Image
from pipeline import CLASSES, prepare, run

if __name__ == '__main__':
    out = Path('artifacts/demo')
    if out.exists():
        raise SystemExit('artifacts/demo already exists; use existing demo or archive it manually')
    with tempfile.TemporaryDirectory() as directory:
        root = Path(directory)
        rng = np.random.default_rng(42)
        for label in CLASSES:
            (root/label).mkdir()
            for i in range(3):
                Image.fromarray(rng.integers(0,256,(32,32,3),dtype=np.uint8)).save(root/label/f'{i}.png')
        manifest = root/'manifest.json'
        prepare(argparse.Namespace(root=root,source='SYNTHETIC DEMO ONLY',manifest=manifest))
        out.mkdir(parents=True)
        (out/'DEMO').write_text('Mode uji — model dummy, bukan hasil identifikasi valid',encoding='utf-8')
        run(argparse.Namespace(command='train',manifest=manifest,artifacts=out,epochs=1,weights='none'))
