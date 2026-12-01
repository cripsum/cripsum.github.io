<?php
declare(strict_types=1);

/**
 * Il codice d'esempio delle guide della documentazione, per linguaggio. Gli
 * esempi delle singole rotte li scrive invece assets/api-docs/api-docs.js.
 *
 * @return array<string, array<string, string>> guida => linguaggio => codice
 */
function api_docs_guide_code(string $lang): array
{
    $en = $lang === 'en';
    $c = static fn(string $it, string $eng): string => $en ? $eng : $it;

    return [
        'intro' => [
            'curl' => 'curl https://cripsum.com/api/v1/users/cripsum',
            'js' => "const res = await fetch('https://cripsum.com/api/v1/users/cripsum');\nconst { success, data, error } = await res.json();\n\nif (success) {\n  console.log(data.display_name, data.avatar_url);\n} else {\n  console.error(error.code, error.message);\n}",
            'python' => "import requests\n\nres = requests.get('https://cripsum.com/api/v1/users/cripsum', timeout=10)\nbody = res.json()\n\nif body['success']:\n    print(body['data']['display_name'])\nelse:\n    print(body['error']['code'])",
            'node' => "// Node 18+\nconst res = await fetch('https://cripsum.com/api/v1/users/cripsum');\nconst { data } = await res.json();\n\nconsole.log(data.display_name);",
        ],
        'keys' => [
            'curl' => "curl https://cripsum.com/api/v1/me \\\n  -H \"Authorization: Bearer \$CRIPSUM_TOKEN\"",
            'js' => "// " . $c('Solo su un server: in una pagina la chiave la leggono tutti', 'On a server only: in a page everyone can read the key') . "\nconst res = await fetch('https://cripsum.com/api/v1/me', {\n  headers: { Authorization: `Bearer \${token}` }\n});\nconst { data } = await res.json();",
            'python' => "import os, requests\n\nres = requests.get(\n    'https://cripsum.com/api/v1/me',\n    headers={'Authorization': f\"Bearer {os.environ['CRIPSUM_TOKEN']}\"},\n    timeout=10,\n)\nprint(res.json()['data']['username'])",
            'node' => "const res = await fetch('https://cripsum.com/api/v1/me', {\n  headers: { Authorization: `Bearer \${process.env.CRIPSUM_TOKEN}` }\n});\nconst { data } = await res.json();",
        ],
        // 1. Mandare l'utente su Cripsum.
        'connect1' => [
            'curl' => "# " . $c('verifier: 43 caratteri a caso; challenge: il suo SHA-256', 'verifier: 43 random characters; challenge: its SHA-256') . "\nverifier=\$(openssl rand -base64 32 | tr '+/' '-_' | tr -d '=')\nchallenge=\$(printf %s \"\$verifier\" | openssl dgst -sha256 -binary \\\n  | openssl base64 | tr '+/' '-_' | tr -d '=')\n\necho \"https://cripsum.com/oauth/authorize?response_type=code\\\n&client_id=\$CLIENT_ID&redirect_uri=https%3A%2F%2F" . 'example.com' . "%2Fcallback\\\n&scope=profile:read%20games:read&state=\$(openssl rand -hex 16)\\\n&code_challenge=\$challenge&code_challenge_method=S256\"",
            'js' => "const b64 = (bytes) => btoa(String.fromCharCode(...bytes))\n  .replace(/\\+/g, '-').replace(/\\//g, '_').replace(/=/g, '');\nconst random = () => b64(crypto.getRandomValues(new Uint8Array(32)));\n\nconst verifier = random();\nconst state = random();\nsessionStorage.setItem('verifier', verifier);\nsessionStorage.setItem('state', state);\n\nconst hash = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(verifier));\nconst url = new URL('https://cripsum.com/oauth/authorize');\nurl.search = new URLSearchParams({\n  response_type: 'code',\n  client_id: 'cri_…',\n  redirect_uri: 'https://example.com/callback',\n  scope: 'profile:read games:read',\n  state,\n  code_challenge: b64(new Uint8Array(hash)),\n  code_challenge_method: 'S256'\n});\nlocation.href = url;",
            'python' => "import base64, hashlib, secrets\nfrom urllib.parse import urlencode\n\nverifier = secrets.token_urlsafe(32)\nstate = secrets.token_urlsafe(32)\nchallenge = base64.urlsafe_b64encode(\n    hashlib.sha256(verifier.encode()).digest()).rstrip(b'=').decode()\n\n# " . $c('tieni verifier e state nella sessione', 'keep verifier and state in the session') . "\nurl = 'https://cripsum.com/oauth/authorize?' + urlencode({\n    'response_type': 'code',\n    'client_id': CLIENT_ID,\n    'redirect_uri': 'https://example.com/callback',\n    'scope': 'profile:read games:read',\n    'state': state,\n    'code_challenge': challenge,\n    'code_challenge_method': 'S256',\n})",
            'node' => "import { createHash, randomBytes } from 'node:crypto';\n\nconst verifier = randomBytes(32).toString('base64url');\nconst state = randomBytes(32).toString('base64url');\nconst challenge = createHash('sha256').update(verifier).digest('base64url');\n\n// " . $c('tieni verifier e state nella sessione', 'keep verifier and state in the session') . "\nconst url = new URL('https://cripsum.com/oauth/authorize');\nurl.search = new URLSearchParams({\n  response_type: 'code',\n  client_id: process.env.CLIENT_ID,\n  redirect_uri: 'https://example.com/callback',\n  scope: 'profile:read games:read',\n  state,\n  code_challenge: challenge,\n  code_challenge_method: 'S256'\n});",
        ],
        // 2. Scambiare il codice.
        'connect2' => [
            'curl' => "curl -X POST https://cripsum.com/oauth/token \\\n  -d grant_type=authorization_code \\\n  -d code=\"\$CODE\" \\\n  -d redirect_uri=https://example.com/callback \\\n  -d client_id=\"\$CLIENT_ID\" \\\n  -d code_verifier=\"\$verifier\"",
            'js' => "const back = new URLSearchParams(location.search);\nif (back.get('state') !== sessionStorage.getItem('state')) throw new Error('state');\n\nconst res = await fetch('https://cripsum.com/oauth/token', {\n  method: 'POST',\n  body: new URLSearchParams({\n    grant_type: 'authorization_code',\n    code: back.get('code'),\n    redirect_uri: 'https://example.com/callback',\n    client_id: 'cri_…',\n    code_verifier: sessionStorage.getItem('verifier')\n  })\n});\nconst { access_token, refresh_token } = await res.json();",
            'python' => "# " . $c('prima controlla che state sia quello della sessione', 'first check that state matches the session') . "\nres = requests.post('https://cripsum.com/oauth/token', data={\n    'grant_type': 'authorization_code',\n    'code': request.args['code'],\n    'redirect_uri': 'https://example.com/callback',\n    'client_id': CLIENT_ID,\n    'client_secret': CLIENT_SECRET,  # " . $c('solo app riservate', 'confidential apps only') . "\n    'code_verifier': session['verifier'],\n}, timeout=10)\ntoken = res.json()['access_token']",
            'node' => "// " . $c('prima controlla che state sia quello della sessione', 'first check that state matches the session') . "\nconst res = await fetch('https://cripsum.com/oauth/token', {\n  method: 'POST',\n  body: new URLSearchParams({\n    grant_type: 'authorization_code',\n    code: req.query.code,\n    redirect_uri: 'https://example.com/callback',\n    client_id: process.env.CLIENT_ID,\n    client_secret: process.env.CLIENT_SECRET, // " . $c('solo app riservate', 'confidential apps only') . "\n    code_verifier: req.session.verifier\n  })\n});\nconst { access_token, refresh_token } = await res.json();",
        ],
        // 3. Rinnovare.
        'connect3' => [
            'curl' => "curl -X POST https://cripsum.com/oauth/token \\\n  -d grant_type=refresh_token \\\n  -d refresh_token=\"\$REFRESH_TOKEN\" \\\n  -d client_id=\"\$CLIENT_ID\"",
            'js' => "const res = await fetch('https://cripsum.com/oauth/token', {\n  method: 'POST',\n  body: new URLSearchParams({\n    grant_type: 'refresh_token',\n    refresh_token,\n    client_id: 'cri_…'\n  })\n});\n// " . $c('il refresh token cambia ogni volta: salva quello nuovo', 'the refresh token changes every time: store the new one') . "\nconst next = await res.json();",
            'python' => "res = requests.post('https://cripsum.com/oauth/token', data={\n    'grant_type': 'refresh_token',\n    'refresh_token': saved_refresh_token,\n    'client_id': CLIENT_ID,\n    'client_secret': CLIENT_SECRET,\n}, timeout=10)\n# " . $c('il refresh token cambia ogni volta: salva quello nuovo', 'the refresh token changes every time: store the new one') . "\nsaved_refresh_token = res.json()['refresh_token']",
            'node' => "const res = await fetch('https://cripsum.com/oauth/token', {\n  method: 'POST',\n  body: new URLSearchParams({\n    grant_type: 'refresh_token',\n    refresh_token: saved,\n    client_id: process.env.CLIENT_ID,\n    client_secret: process.env.CLIENT_SECRET\n  })\n});\n// " . $c('il refresh token cambia ogni volta: salva quello nuovo', 'the refresh token changes every time: store the new one') . "\nsaved = (await res.json()).refresh_token;",
        ],
        'button' => [
            'html' => "<a class=\"cripsum-connect\" href=\"/login/cripsum\">\n  " . $c('Collega con Cripsum™', 'Connect with Cripsum™') . "\n</a>\n\n<style>\n  .cripsum-connect {\n    display: inline-flex;\n    padding: 0.7rem 1.4rem;\n    border-radius: 999px;\n    background: #f5f5f7;\n    color: #000;\n    font: 500 1rem Poppins, sans-serif;\n    text-decoration: none;\n  }\n</style>",
        ],
    ];
}
