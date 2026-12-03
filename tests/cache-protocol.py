"""Local deterministic transport fixtures: no external servers, no real cache writes."""
import json, socket, ssl, subprocess, tempfile, threading, time
from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
PHP=ROOT/"tests/cache-services.php"
INFO=(b"# Server\r\nredis_version:7.0.15\r\nuptime_in_seconds:1234\r\n"
      b"# Memory\r\nused_memory:1048576\r\nmaxmemory:268435456\r\n"
      b"# Stats\r\nkeyspace_hits:90\r\nkeyspace_misses:10\r\nevicted_keys:0\r\n"
      b"# Keyspace\r\ndb0:keys=11,expires=4,avg_ttl=0\r\n")
STATS=b"STAT version 1.6.25\r\nSTAT bytes 100\r\nSTAT limit_maxbytes 1000\r\nSTAT curr_items 0\r\nSTAT get_hits 9\r\nSTAT get_misses 1\r\nEND\r\n"
def command(f):
    line=f.readline()
    assert line.startswith(b"*"),line
    n=int(line[1:])
    result=[]
    for _ in range(n):
        size=f.readline()
        assert size.startswith(b"$")
        result.append(f.read(int(size[1:])))
        assert f.read(2)==b"\r\n"
    return result
def run_fixture(kind, behavior, profile=None, tls=None, socket_path=None):
    if socket_path:
        listener=socket.socket(socket.AF_UNIX,socket.SOCK_STREAM)
        listener.bind(socket_path)
        config={"host":socket_path,"scheme":"unix"}
    else:
        listener=socket.socket()
        listener.bind(("127.0.0.1",0))
        config={"host":"127.0.0.1","port":listener.getsockname()[1]}
    config.update(profile or {})
    listener.listen(1);listener.settimeout(3)
    error=[];observed=[]
    def serve():
        try:
            conn,_=listener.accept()
            with conn:
                conn.settimeout(2)
                if tls: conn=tls.wrap_socket(conn,server_side=True)
                with conn:
                    f=conn.makefile("rb")
                    if behavior=="tls-fail":
                        assert f.readline()==b"";return
                    if kind=="redis":
                        if "password" in config:
                            expected=config["password"]
                            auth=command(f);observed.append(auth[0])
                            assert auth==([b"AUTH"]+([str(x).encode() for x in expected] if isinstance(expected,list) else [expected.encode()]))
                            if behavior=="bad-auth":conn.sendall(b"-WRONGPASS private-secret\r\n");return
                            conn.sendall(b"+OK\r\n")
                        assert command(f)==[b"PING"];observed.append(b"PING")
                        if behavior=="timeout":time.sleep(0.9);return
                        conn.sendall(b"+PONG\r\n")
                        assert command(f)==[b"INFO"];observed.append(b"INFO")
                        if behavior=="deny":conn.sendall(b"-NOPERM private-server\r\n")
                        elif behavior=="oversized":conn.sendall(b"$65537\r\n")
                        elif behavior=="truncated":conn.sendall(b"$1000\r\nshort")
                        else:conn.sendall(b"$"+str(len(INFO)).encode()+b"\r\n"+INFO+b"\r\n")
                    else:
                        assert f.readline()==b"stats\r\n";observed.append(b"stats")
                        if behavior=="oversized":conn.sendall(b"STAT private "+b"x"*4096+b"\r\n")
                        elif behavior=="truncated":conn.sendall(STATS[:-5])
                        else:conn.sendall(STATS)
        except (ssl.SSLError,ConnectionResetError,BrokenPipeError) as exc:
            if behavior!="tls-fail":error.append(type(exc).__name__)
        except Exception as exc:error.append(repr(exc))
        finally:listener.close()
    thread=threading.Thread(target=serve,daemon=True);thread.start()
    start=time.monotonic()
    p=subprocess.run(["php",str(PHP),"probe",json.dumps(config),kind],capture_output=True,text=True,timeout=4)
    elapsed=time.monotonic()-start
    thread.join(4)
    assert not thread.is_alive() and not error,error
    assert p.returncode==0 and not p.stderr,(p.returncode,p.stderr)
    assert "private-secret" not in p.stdout and "private-server" not in p.stdout and "fixture-pass" not in p.stdout
    packet=json.loads(p.stdout)
    assert elapsed<2.5,elapsed
    return packet,observed
r,commands=run_fixture("redis","ok",{"password":["monitor","fixture-pass"]})
assert r["status"]=="connected" and r["stats"]["items"]==11 and r["stats"]["limit"]==268435456
assert commands==[b"AUTH",b"PING",b"INFO"]
r,commands=run_fixture("redis","bad-auth",{"password":"fixture-pass"})
assert r["status"]=="not_verified" and commands==[b"AUTH"]
for behavior in ["deny","oversized","truncated"]:
    r,commands=run_fixture("redis",behavior)
    assert r["status"]=="stats_unavailable" and "stats" not in r and commands==[b"PING",b"INFO"]
r,commands=run_fixture("redis","timeout")
assert r["status"]=="not_verified" and commands==[b"PING"]
r,commands=run_fixture("memcached","ok")
assert r["status"]=="connected" and r["stats"]["items"]==0 and commands==[b"stats"]
for behavior in ["oversized","truncated"]:
    r,_=run_fixture("memcached",behavior)
    assert r["status"]=="not_verified" and "stats" not in r
with tempfile.TemporaryDirectory(prefix="wpi-cache-") as tmp:
    r,_=run_fixture("redis","ok",socket_path=str(Path(tmp)/"cache.sock"))
    assert r["status"]=="connected"
    cert=Path(tmp)/"cert.pem";key=Path(tmp)/"key.pem"
    subprocess.run(["openssl","req","-x509","-newkey","rsa:2048","-nodes","-days","1","-subj","/CN=localhost","-addext","subjectAltName=DNS:localhost","-keyout",str(key),"-out",str(cert)],check=True,capture_output=True)
    ctx=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);ctx.load_cert_chain(cert,key)
    r,_=run_fixture("redis","ok",{"scheme":"tls","peer_name":"localhost","cafile":str(cert)},tls=ctx)
    assert r["status"]=="connected",r
    r,commands=run_fixture("redis","tls-fail",{"scheme":"tls","peer_name":"wrong.invalid","cafile":str(cert)},tls=ctx)
    assert r["status"]=="unreachable" and commands==[]
print("PASS: 12 local protocol cases; Redis ACL authentication, fixed PING/INFO and stats commands, denied/oversized/truncated responses, deadline, Unix socket, verified TLS and rejected certificate mismatch.")
