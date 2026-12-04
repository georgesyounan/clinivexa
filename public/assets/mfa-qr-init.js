/* Generate enrollment QR locally; the authenticator URI never leaves this page. */
(function () {
  function renderMfaQr() {
    var target = document.getElementById('clinivexa-mfa-qr');
    if (!target || !target.getAttribute('data-otpauth')) return;
    if (typeof window.QRCode !== 'function') {
      target.textContent = 'QR code could not be loaded. Use the setup key below.';
      return;
    }
    target.style.display = 'inline-flex';
    target.style.padding = '12px';
    target.style.background = '#fff';
    target.style.border = '1px solid #e5e7eb';
    target.style.borderRadius = '12px';
    target.style.maxWidth = '100%';
    target.setAttribute('role', 'img');
    target.setAttribute('aria-label', 'Authenticator setup QR code');
    new window.QRCode(target, {
      text: target.getAttribute('data-otpauth'),
      width: 224,
      height: 224,
      colorDark: '#211a32',
      colorLight: '#ffffff',
      correctLevel: window.QRCode.CorrectLevel.M
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderMfaQr, { once: true });
  } else {
    renderMfaQr();
  }
}());
