Two-factor authentication (TOTP, RFC 6238) for the XigmaNAS WebGUI.

Apply from the root of a trunk working copy:
    patch -p1 < totp-login.patch      (or: git apply totp-login.patch)

Off by default. Enable it in System > Advanced > "Two-factor authentication";
users then set it up in System > Two-factor authentication (QR code + 10 one-time
recovery codes). Console menu option 3 (Reset WebGUI Password) also turns it off.
New files: etc/inc/common/{totp,totpvault,totpstate,totpaccount,qrcode}.php,
www/system_totp.php. Pure PHP, no packages needed.
