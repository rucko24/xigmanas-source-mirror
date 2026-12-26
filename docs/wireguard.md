# WireGuard VPN

:::{note}
New in 15.2 and 14.5.0.5.
:::

WireGuard gives your phone or laptop a safe way to the NAS from outside. The WebGUI does not have to be
reachable from the internet.

## Set up the NAS

1. Open **Services > WireGuard > Settings**.
2. **Interface Address**: the address of the NAS inside the tunnel, for example `10.99.0.1/24`. Use a
   network that is not used anywhere else.
3. **UDP Port**: `51820` is the default.
4. Enable the service, save and apply. A key pair is created.
5. Forward this UDP port in your router to the NAS.

## Add a phone or a laptop

Install the WireGuard app on the device and create a tunnel there. Then go to **Peers > Add**:

| Field | Value |
|---|---|
| Name | For example `phone` |
| Public Key | The public key shown by the app |
| Allowed IPs | The address of this device, `10.99.0.2/32` |
| Endpoint | Empty, a phone has no fixed address |

The configuration of the device:

```ini
[Interface]
PrivateKey = <created by the app>
Address = 10.99.0.2/32

[Peer]
PublicKey = <public key of the NAS>
AllowedIPs = 10.99.0.0/24
Endpoint = vpn.example.com:51820
PersistentKeepalive = 25
```

Each device needs its own key and its own address.

## It does not work

- **WireGuard is enabled but not running:** run `/etc/rc.d/wireguard start` in a shell to see the reason.
- **No connection:** run `wg show` in a shell. Without a *latest handshake* the packets do not arrive.
  Check the port in the router and the public keys on both sides.
- **Connected, but the WebGUI answers with error 403:** add `10.99.0.0/24` to
  **System > General > Hosts Allow**.
- **`0.0.0.0/0` has no effect:** the NAS does not add a default route for a peer.
