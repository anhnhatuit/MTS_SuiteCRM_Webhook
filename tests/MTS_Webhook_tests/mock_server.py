"""Mock webhook receiver for the MTS "Call Webhook" workflow action tests.

HTTP (keep-alive, needed for NTLM) on --port, HTTPS requiring a client certificate on --tls-port.
Every request is recorded; GET /_requests returns them as JSON, DELETE /_requests clears them.

Routes: /echo (200), /status/<code>, /redirect (302), /digest (Digest challenge, user u1 / p1),
        /ntlm (3-message NTLM handshake), /token (OAuth 2.0 client credentials: cid / "c:s&cret").
"""
import argparse
import base64
import hashlib
import json
import ssl
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse, unquote

REQUESTS = []
LOCK = threading.Lock()
DIGEST_USER, DIGEST_PASS, DIGEST_REALM, DIGEST_NONCE = 'u1', 'p1', 'test', 'abc123'
CLIENT_ID, CLIENT_SECRET = 'cid', 'c:s&cret'
# Credentials of the n8n test workflow (n8n_suitecrm_webhook_test.json), accepted too.
N8N_CLIENTS = {'suitecrm-client': 'client-secret-123'}
# Type-2 challenge sample from the Davenport NTLM documentation.
NTLM_T2 = ('TlRMTVNTUAACAAAADAAMADAAAAABAoEAASNFZ4mrze8AAAAAAAAAAGIAYgA8AAAARABPAE0AQQBJAE4AAgAMAEQATwBNAEEASQBOAAEADABTAE'
           'UAUgBWAEUAUgAEABQAZABvAG0AYQBpAG4ALgBjAG8AbQADACIAcwBlAHIAdgBlAHIALgBkAG8AbQBhAGkAbgAuAGMAbwBtAAAAAAA=')


def md5(text):
    return hashlib.md5(text.encode()).hexdigest()


class Handler(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *args):
        pass

    def reply(self, code, body=b'', headers=None):
        self.send_response(code)
        for name, value in (headers or {}).items():
            self.send_header(name, value)
        self.send_header('Content-Length', str(len(body)))
        self.end_headers()
        if self.command != 'HEAD':  # a HEAD response carries no body
            self.wfile.write(body)

    def record(self, body, **extra):
        cert = self.connection.getpeercert() if isinstance(self.connection, ssl.SSLSocket) else None
        entry = {
            'method': self.command,
            'path': urlparse(self.path).path,
            'query': urlparse(self.path).query,
            'headers': {k.lower(): v for k, v in self.headers.items()},
            'body': body.decode('utf-8', 'replace'),
            'client_cert': bool(cert),
        }
        entry.update(extra)
        with LOCK:
            REQUESTS.append(entry)

    def handle_any(self):
        body = self.rfile.read(int(self.headers.get('Content-Length', 0) or 0))
        path = urlparse(self.path).path
        auth = self.headers.get('Authorization', '')

        if path == '/_requests':
            with LOCK:
                data = json.dumps(REQUESTS).encode()
                if self.command == 'DELETE':
                    REQUESTS.clear()
            return self.reply(200, data, {'Content-Type': 'application/json'})

        if path == '/token' or path.endswith('/oauth/token'):
            form = {k: v[0] for k, v in parse_qs(body.decode()).items()}
            cid, secret, via = form.get('client_id'), form.get('client_secret'), 'body'
            if auth.startswith('Basic '):
                cid, secret = [unquote(p) for p in base64.b64decode(auth[6:]).decode().split(':', 1)]
                via = 'basic'
            self.record(body, token_request={'via': via, 'form': form})
            valid = (cid == CLIENT_ID and secret == CLIENT_SECRET) or N8N_CLIENTS.get(cid) == secret
            if not valid or form.get('grant_type') != 'client_credentials':
                return self.reply(401, b'{"error":"invalid_client"}', {'Content-Type': 'application/json'})
            token = json.dumps({'access_token': 'tok-' + via, 'token_type': 'Bearer', 'expires_in': 3600}).encode()
            return self.reply(200, token, {'Content-Type': 'application/json'})

        if path == '/digest':
            if not auth.startswith('Digest '):
                challenge = 'Digest realm="%s",qop="auth",nonce="%s",opaque="xyz"' % (DIGEST_REALM, DIGEST_NONCE)
                return self.reply(401, b'', {'WWW-Authenticate': challenge})
            parts = dict(p.strip().split('=', 1) for p in auth[7:].split(','))
            parts = {k: v.strip('"') for k, v in parts.items()}
            ha1 = md5('%s:%s:%s' % (DIGEST_USER, DIGEST_REALM, DIGEST_PASS))
            ha2 = md5('%s:%s' % (self.command, parts.get('uri', '')))
            expected = md5(':'.join([ha1, parts.get('nonce', ''), parts.get('nc', ''), parts.get('cnonce', ''), parts.get('qop', ''), ha2]))
            valid = parts.get('response') == expected
            self.record(body, digest_valid=valid)
            return self.reply(200 if valid else 401, b'ok' if valid else b'')

        if path == '/ntlm':
            if not auth.startswith('NTLM '):
                return self.reply(401, b'', {'WWW-Authenticate': 'NTLM'})
            msg = base64.b64decode(auth[5:])
            if msg[8] == 1:
                return self.reply(401, b'', {'WWW-Authenticate': 'NTLM ' + NTLM_T2})
            self.record(body, ntlm_type3=msg[8] == 3, ntlm_user=('u\x001'.encode() in msg or b'u1' in msg))
            return self.reply(200, b'ok')

        self.record(body)
        if path.startswith('/status/'):
            return self.reply(int(path.split('/')[2]), b'{"error":"mock"}')
        if path == '/redirect':
            return self.reply(302, b'', {'Location': '/echo'})
        return self.reply(200, b'ok')

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = do_HEAD = do_OPTIONS = handle_any


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--port', type=int, required=True)
    parser.add_argument('--tls-port', type=int, required=True)
    parser.add_argument('--cert-dir', required=True)
    args = parser.parse_args()

    plain = ThreadingHTTPServer(('127.0.0.1', args.port), Handler)
    tls = ThreadingHTTPServer(('127.0.0.1', args.tls_port), Handler)
    ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
    ctx.load_cert_chain(args.cert_dir + '/server.pem', args.cert_dir + '/server.key')
    ctx.load_verify_locations(args.cert_dir + '/ca.pem')
    ctx.verify_mode = ssl.CERT_REQUIRED
    tls.socket = ctx.wrap_socket(tls.socket, server_side=True)

    threading.Thread(target=tls.serve_forever, daemon=True).start()
    print('ready', flush=True)
    plain.serve_forever()


if __name__ == '__main__':
    main()
