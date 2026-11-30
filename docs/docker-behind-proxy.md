# Running the stack behind a local proxy

If your machine reaches the internet through a local proxy (e.g. a VPN client listening on
`127.0.0.1:10810`), three different things need it, and each is configured separately.

| Who downloads | What | How it finds the proxy |
|---|---|---|
| Docker daemon | Images (`postgres`, `rabbitmq`, `frankenphp`...) | `/etc/docker/daemon.json` → `proxies` |
| Build steps and containers | apt, pecl, Composer, npm | `~/.docker/config.json` → `proxies`, using the **bridge IP** |
| Containers → proxy | A route from the Docker network to the proxy | the proxy must listen on the bridge IP |

The symptom `pull access denied ... denied: RBAC: access denied` usually means the daemon is
going out *without* the proxy.

## 1. Docker daemon (image pulls)

```json
// /etc/docker/daemon.json  (keep any settings you already have, e.g. "bip")
{
  "proxies": {
    "http-proxy": "http://127.0.0.1:10810",
    "https-proxy": "http://127.0.0.1:10810",
    "no-proxy": "localhost,127.0.0.0/8,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16"
  }
}
```

```bash
python3 -m json.tool /etc/docker/daemon.json >/dev/null && sudo systemctl restart docker
docker pull hello-world
```

## 2. Builds and containers

Inside a container, `127.0.0.1` is the container itself. Containers reach the host through the
bridge IP (`ip addr show docker0`, e.g. `172.31.0.1`).

```json
// ~/.docker/config.json
{
  "proxies": {
    "default": {
      "httpProxy": "http://172.31.0.1:10810",
      "httpsProxy": "http://172.31.0.1:10810",
      "noProxy": "localhost,127.0.0.1,database,rabbitmq,php"
    }
  }
}
```

`noProxy` keeps traffic between the services off the proxy.

## 3. Make the proxy reachable from Docker networks

Most proxy apps listen on `127.0.0.1` only. Rather than exposing the proxy to your whole LAN,
forward just the bridge IP:

```bash
sudo apt install -y socat
sudo tee /etc/systemd/system/docker-proxy-forward.service >/dev/null <<'EOF'
[Unit]
Description=Forward Docker networks to the local proxy
After=docker.service
Requires=docker.service

[Service]
ExecStart=/usr/bin/socat TCP-LISTEN:10810,bind=172.31.0.1,fork,reuseaddr TCP:127.0.0.1:10810
Restart=always

[Install]
WantedBy=multi-user.target
EOF
sudo systemctl daemon-reload && sudo systemctl enable --now docker-proxy-forward
```

Verify it from a container:

```bash
docker run --rm -e http_proxy=http://172.31.0.1:10810 alpine wget -q -O /dev/null http://deb.debian.org/debian/ && echo OK
```

If this fails with a timeout rather than "refused", a firewall is in the way:
`sudo ufw allow in on docker0 to any port 10810 proto tcp`.
