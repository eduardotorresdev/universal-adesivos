"""Faixas da Play Store sem abrir o Play Console.

Uso: python3 play-tracks.py list | promote <faixa> <versionCode>
Faixas: alpha (teste fechado, padrão), production. Não usar internal. Requer PyJWT.
"""
import json, sys, time, urllib.request, jwt
import os
KEY = os.environ.get('PLAY_KEY', os.path.expanduser('~/credentials/universal-adesivos/play-service-account.json'))
PKG = 'com.universaladesivos.app'
API = f'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/{PKG}'
sa = json.load(open(KEY))
now = int(time.time())
assertion = jwt.encode({'iss': sa['client_email'], 'scope': 'https://www.googleapis.com/auth/androidpublisher',
                        'aud': sa['token_uri'], 'iat': now, 'exp': now + 3600}, sa['private_key'], algorithm='RS256')
tok = json.load(urllib.request.urlopen(sa['token_uri'], data=f'grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer&assertion={assertion}'.encode()))['access_token']

def call(method, path, body=None):
    req = urllib.request.Request(API + path, method=method, data=json.dumps(body).encode() if body is not None else None,
                                 headers={'Authorization': f'Bearer {tok}', 'Content-Type': 'application/json'})
    try:
        r = urllib.request.urlopen(req).read(); return json.loads(r) if r else {}
    except urllib.error.HTTPError as e:
        sys.exit(f'{method} {path}: {e.code} {e.read().decode()[:800]}')

edit = call('POST', '/edits', {})['id']
if sys.argv[1] == 'list':
    for t in call('GET', f'/edits/{edit}/tracks')['tracks']:
        print(t['track'], [(r.get('name'), r.get('versionCodes'), r.get('status'), r.get('userFraction')) for r in t.get('releases', [])])
    call('DELETE', f'/edits/{edit}')
elif sys.argv[1] == 'promote':  # promote <track> <versionCode>
    track, vc = sys.argv[2], sys.argv[3]
    print(call('PUT', f'/edits/{edit}/tracks/{track}', {'track': track, 'releases': [{'name': f'{vc} (1.0.0)', 'versionCodes': [vc], 'status': 'completed'}]}))
    print(call('POST', f'/edits/{edit}:commit', None))
