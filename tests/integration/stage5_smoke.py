"""Isolated Windows/Laragon browser-route and worker smoke test."""
import io
import os
from pathlib import Path
import re
import subprocess
import socket
import sys
import tempfile
import time
from contextlib import ExitStack

import httpx
import numpy as np
from PIL import Image

ROOT = Path(__file__).resolve().parents[2]
ML = ROOT / 'ml-service'
PHP = ['php', '-d', 'extension=pdo_sqlite', '-d', 'variables_order=EGPCS']
def port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return sock.getsockname()[1]


def wait(check, seconds=120):
    end = time.monotonic() + seconds
    while time.monotonic() < end:
        try:
            result = check()
            if result:
                return result
        except (httpx.TransportError, OSError, ValueError):
            pass
        time.sleep(.3)
    raise AssertionError('Timeout waiting for ' + str(check))


def stop(process):
    if process.poll() is None:
        process.terminate()
        process.wait(timeout=20)


def png(seed):
    data = io.BytesIO()
    pixels = np.random.default_rng(seed).integers(0, 256, (40, 40, 3), dtype=np.uint8)
    Image.fromarray(pixels).save(data, format='PNG')
    return data.getvalue()


def smoke(folder):
    web_port, api_port = port(), port()
    web_url, api_url = f'http://127.0.0.1:{web_port}', f'http://127.0.0.1:{api_port}'
    storage = folder / 'storage'
    for path in ('logs', 'framework/views', 'framework/sessions', 'framework/cache/data'):
        (storage / path).mkdir(parents=True)
    database = folder / 'isolated.sqlite'
    database.touch()
    runs = storage / 'app/private/experiments/runs'
    env = dict(os.environ, APP_ENV='local', APP_URL=web_url, DB_CONNECTION='sqlite',
               DB_DATABASE=str(database), DB_URL='', LARAVEL_STORAGE_PATH=str(storage),
               APP_CONFIG_CACHE=str(folder / 'unused-config-cache.php'),
               SESSION_DRIVER='file', CACHE_STORE='file', PYTHON_SERVICE_URL=api_url,
               ML_RUNS_ROOT=str(runs), ML_ACTIVATION_TOKEN='isolated-fixture-token',
               MODEL_ARTIFACTS=str(ML / 'artifacts/demo'), ML_DEMO='1',
               TF_NUM_INTRAOP_THREADS='2', TF_NUM_INTEROP_THREADS='2',
               DEMO_ADMIN_EMAIL='stage5@example.test', DEMO_ADMIN_PASSWORD='stage5-fixture-password')

    def artisan(*args):
        subprocess.run([*PHP, 'artisan', *args], cwd=ROOT, env=env, check=True)

    artisan('migrate', '--seed', '--force')
    artisan('db:seed', '--class=LocalAdminSeeder', '--force')
    with ExitStack() as stack:
        def launch(name, command, cwd=ROOT):
            log = stack.enter_context((folder / (name + '.log')).open('wb'))
            proc = subprocess.Popen(command, cwd=cwd, env=env, stdout=log, stderr=subprocess.STDOUT)
            stack.callback(stop, proc)
            return proc

        server = launch('api', [sys.executable, '-m', 'uvicorn', 'api:app', '--host', '127.0.0.1', '--port', str(api_port)], ML)
        launch('web', [*PHP, '-S', f'127.0.0.1:{web_port}', '-t', 'public', 'public/index.php'])
        with httpx.Client(base_url=web_url, timeout=65) as web:
            page = wait(lambda: web.get('/login').raise_for_status())
            baseline = wait(lambda: httpx.get(api_url + '/health').json().get('model_version'))

            def csrf(page):
                return re.search(r'name="_token" value="([^"]+)"', page.text)[1]

            def post(url, fields=None, files=None):
                return web.post(url, data=dict(fields or {}, _token=csrf(web.get('/experiments'))), files=files)

            assert web.post('/login', data={'_token': csrf(page), 'email': env['DEMO_ADMIN_EMAIL'],
                                           'password': env['DEMO_ADMIN_PASSWORD']}).status_code == 302
            assert web.get('/experiments').status_code == 200
            for label in range(1, 7):
                photos = [('images[]', (f'{label}-{i}.png', png(label*10+i), 'image/png')) for i in range(3)]
                response = post('/dataset', {'disorder_class_id': label, 'source': 'other',
                                             'source_note': 'Synthetic fixture'}, photos)
                assert response.status_code == 302, response.text[:400]
            response = post('/experiments/snapshot')
            assert response.status_code == 302, response.text[:400]
            location = response.headers['location']
            snapshot = location.split('snapshot=')[1]
            assert (runs.parent / 'snapshots' / snapshot / 'audit.json').is_file(), 'Storage fixture must be isolated'
            assert 'Latih Model Baru' in web.get(location).text, (runs.parent / 'snapshots' / snapshot / 'audit.json').read_text()
            assert web.post('/dataset/1', data={'_token': csrf(web.get('/experiments')),
                                               '_method': 'DELETE'}).status_code == 302
            fields = dict(snapshot=snapshot, labels=1, provenance=1, groups=1, epochs=2)
            assert post('/experiments', fields).status_code == 302
            assert post('/experiments', fields).status_code == 302
            assert 'Training sudah mengantre' in web.get('/experiments').text
            run, = [item for item in runs.iterdir() if item.is_dir()]
            worker = launch('worker', [*PHP, 'artisan', 'queue:work', 'model-training',
                                       '--queue=model-training', '--sleep=1', '--timeout=0'])

            def predict():
                result = httpx.post(api_url + '/predict', files={'image': ('synthetic.png', png(3), 'image/png')}, timeout=30)
                assert result.status_code == 200, result.text
                assert result.json()['is_demo']
                return result.json()['model_version']

            def stage():
                import json
                return json.loads((run / 'status.json').read_text())['stage']

            wait(lambda: 'Epoch 1/2' in (run / 'training.log').read_text(encoding='utf-8', errors='replace'))
            assert stage() == 'training' and predict() == baseline
            wait(lambda: stage() in ('done', 'failed'), 180)
            assert stage() == 'done', (run / 'training.log').read_text(errors='replace')
            assert predict() == baseline
            detail = '/experiments/' + run.name
            assert 'Lihat Detail' in web.get('/experiments').text
            assert 'Akurasi uji' in web.get(detail).text
            metrics = run / 'metrics.json'
            content = metrics.read_bytes()
            metrics.write_text('{}')
            assert 'hilang atau tidak konsisten' in web.get(detail).text
            failed = httpx.post(api_url + '/activate/' + run.name, headers={'Authorization': 'Bearer isolated-fixture-token'})
            assert failed.status_code == 422 and predict() == baseline
            metrics.write_bytes(content)
            assert post('/experiments/' + run.name + '/activate').status_code == 302
            assert 'Versi aktif terverifikasi' in web.get('/experiments').text
            version = predict()
            assert version != baseline
            stop(server)
            launch('api-restart', [sys.executable, '-m', 'uvicorn', 'api:app', '--host', '127.0.0.1', '--port', str(api_port)], ML)
            wait(lambda: httpx.get(api_url + '/health').json().get('model_version') == version)
            assert post('/experiments/baseline/activate').status_code == 302
            assert predict() == baseline
            assert post('/experiments', fields).status_code == 302
            failed_run, = [item for item in runs.iterdir() if item.is_dir() and item != run]
            successful_run, run = run, failed_run
            wait(lambda: stage() == 'training')
            stop(worker)
            replacement = launch('worker-restart', [*PHP, 'artisan', 'queue:work', 'model-training',
                                      '--queue=model-training', '--sleep=1', '--timeout=0'])
            assert predict() == baseline
            wait(lambda: stage() == 'failed', 140)
            assert predict() == baseline
            assert successful_run.joinpath('result.json').is_file()
            stop(replacement)
            assert post('/experiments', fields).status_code == 302
            assert 'Training masuk antrean' in web.get('/experiments').text
    print('PASS: snapshot, queue, training, concurrent prediction, invalid artifacts, activation, restart, rollback, worker recovery')


if __name__ == '__main__':
    with tempfile.TemporaryDirectory(prefix='stage5-', dir=ROOT / 'storage') as name:
        try:
            smoke(Path(name))
        except Exception:
            for log in Path(name).rglob('*.log'):
                print(log, log.read_text(errors='replace')[-6000:])
            raise

