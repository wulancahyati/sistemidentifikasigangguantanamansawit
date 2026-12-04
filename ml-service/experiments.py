"""Managed experiments. All paths are assigned by the server."""
import hashlib
import importlib.metadata
import json
import os
import threading
import time
import random
import sqlite3
import sys
from pathlib import Path
from types import SimpleNamespace

from PIL import Image
from pipeline import CLASSES, load_manifest, rgb, run, save


def read(path):
    return json.loads(path.read_text(encoding='utf-8'))


def audit(folder):
    rows = read(folder / 'inventory.json')
    counts = dict.fromkeys(CLASSES, 0)
    issues, warnings, seen = [], [], set()
    for row in rows:
        label = row['label']
        if label not in counts:
            issues.append(f"Label tidak didukung: {label}")
            continue
        counts[label] += 1
        path = folder / row['file']
        try:
            checksum = hashlib.sha256(path.read_bytes()).hexdigest()
            if checksum != row['checksum_sha256']:
                raise ValueError('checksum berbeda')
            with Image.open(path) as image:
                if image.format not in ('PNG', 'JPEG') or max(image.size) > 5000:
                    raise ValueError('format atau dimensi tidak valid')
                image.verify()
            pixels = hashlib.sha256(rgb(path).tobytes()).hexdigest()
            if pixels in seen or checksum in seen:
                raise ValueError('gambar duplikat')
            seen.update((pixels, checksum))
            row.update(path=str(path), pixel_sha256=pixels)
        except Exception as exc:
            issues.append(f"Foto #{row['id']}: {exc}")
    for label, count in counts.items():
        if count < 3:
            issues.append(f'{label}: minimal tiga foto unik')
        elif count < 20:
            warnings.append(f'{label}: hasil holdout dapat kurang stabil')
    if any(not row['source'] for row in rows):
        issues.append('Lengkapi sumber seluruh foto.')
    if any(not row['group'] for row in rows):
        warnings.append('Sebagian foto tanpa kelompok. Kebocoran biologis pada foto tersebut tidak dapat diperiksa.')
    if not issues:
        if any(row.get('split') for row in rows):
            group_splits = {}
            for row in rows:
                row['split'] = row.get('split') or 'train'
                if row['split'] not in ('train', 'validation', 'test'):
                    issues.append(f"Split tidak valid untuk foto #{row['id']}.")
                if row['group']:
                    group_splits.setdefault(row['group'], set()).add(row['split'])
            if any(len(splits) > 1 for splits in group_splits.values()):
                issues.append('Satu kelompok foto tersebar di beberapa split.')
            for label in CLASSES:
                if {row['split'] for row in rows if row['label'] == label} != {'train', 'validation', 'test'}:
                    issues.append(f'{label}: setiap split perlu memiliki foto.')
        elif any(row['group'] for row in rows):
            try:
                grouped_split(rows, counts)
            except ValueError as exc:
                issues.append(str(exc))
        else:
            for label in CLASSES:
                items = sorted((row for row in rows if row['label'] == label), key=lambda row: row['checksum_sha256'])
                random.Random(42).shuffle(items)
                holdout = max(1, round(.15 * len(items)))
                for i, row in enumerate(items):
                    row['split'] = 'validation' if i < holdout else 'test' if i < 2 * holdout else 'train'
    if not issues:
        test = sorted((row['checksum_sha256'], row['label']) for row in rows if row['split'] == 'test')
        save(folder / 'split.json', dict(rows=rows, counts=counts, seed=42, requested_ratios=[.7,.15,.15],
                                        test_sha256=hashlib.sha256(json.dumps(test).encode()).hexdigest()))
    split_counts = {}
    if not issues:
        split_counts = {label: {split: sum(row['label'] == label and row['split'] == split for row in rows)
                                for split in ('train', 'validation', 'test')} for label in CLASSES}
    save(folder / 'audit.json', dict(counts=counts, split_counts=split_counts, issues=issues, warnings=warnings))


def grouped_split(rows, counts):
    from scipy.optimize import Bounds, LinearConstraint, milp
    from scipy.sparse import lil_matrix
    import numpy as np

    groups = {}
    for row in sorted(rows, key=lambda item: item['checksum_sha256']):
        key = ('group', row['group']) if row['group'] else ('photo', row['checksum_sha256'])
        groups.setdefault(key, []).append(row)
    groups = list(groups.values())
    random.Random(42).shuffle(groups)
    # One binary assignment per group/split. Minimize absolute class count deviations.
    n = 3 * len(groups)
    targets = [(label, split, max(1, round(counts[label] * .15)) if split else
                counts[label] - 2 * max(1, round(counts[label] * .15)))
               for label in CLASSES for split in range(3)]
    matrix = lil_matrix((len(groups) + 3 * len(targets), n + len(targets)))
    lower, upper = [1] * len(groups), [1] * len(groups)
    for i in range(len(groups)):
        matrix[i, 3*i:3*i+3] = 1
    for j, (label, split, target) in enumerate(targets):
        index = len(groups) + 3*j
        for i, group in enumerate(groups):
            count = sum(row['label'] == label for row in group)
            matrix[index:index+3, 3*i+split] = count
        matrix[index+1, n+j] = -1
        matrix[index+2, n+j] = 1
        lower.extend([1, -np.inf, target])
        upper.extend([np.inf, target, np.inf])
    result = milp(np.r_[np.zeros(n), np.ones(len(targets))],
                  integrality=np.r_[np.ones(n), np.zeros(len(targets))],
                  bounds=Bounds(0, np.r_[np.ones(n), np.full(len(targets), np.inf)]),
                  constraints=LinearConstraint(matrix.tocsr(), lower, upper), options={'time_limit': 10})
    if result.x is None:
        raise ValueError('Tidak dapat membagi kelompok dengan seluruh kelas terwakili pada setiap split.')
    for i, group in enumerate(groups):
        split = ('train', 'validation', 'test')[result.x[3*i:3*i+3].argmax()]
        for row in group:
            row['split'] = split


def train(folder):
    def watch_worker():
        while True:
            time.sleep(3)
            if time.time() - (folder / 'heartbeat').stat().st_mtime > 90:
                print('Reservasi worker terputus.', file=sys.stderr, flush=True)
                os._exit(1)

    threading.Thread(target=watch_worker, daemon=True).start()
    with sqlite3.connect(folder.parent / 'training-lock.sqlite', timeout=0) as lock:
        lock.execute('BEGIN EXCLUSIVE')
        settings = read(folder / 'request.json')
        manifest = folder / 'split.json'
        print('STAGE preparing', flush=True)
        load_manifest(manifest)
        save(folder / 'libraries.json', {dist.metadata['Name']: dist.version
                                         for dist in importlib.metadata.distributions()})
        args = SimpleNamespace(manifest=manifest, artifacts=folder,
                               epochs=settings['epochs'], weights=settings['weights'])
        if settings['demo']:
            (folder / 'DEMO').touch()
        for command, stage in [('train', 'training'), ('evaluate', 'evaluating')]:
            print(f'STAGE {stage}', flush=True)
            args.command = command
            run(args)
        from model_artifacts import artifact_hashes, load_model
        candidate = load_model(folder, settings['demo'], require_report=True)
        save(folder / 'result.json', dict(version=candidate['version'], evaluation=candidate['evaluation'],
                                          hashes=artifact_hashes(folder)))


if __name__ == '__main__':
    action, path = sys.argv[1:]
    {'audit': audit, 'train': train}[action](Path(path).resolve())
