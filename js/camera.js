(() => {
  'use strict';
  const video = document.getElementById('camera-video');
  const preview = document.getElementById('camera-preview');
  const placeholder = document.getElementById('camera-placeholder');
  const message = document.getElementById('camera-message');
  const openButton = document.getElementById('camera-open');
  const captureButton = document.getElementById('camera-capture');
  const retakeButton = document.getElementById('camera-retake');
  const confirmButton = document.getElementById('camera-confirm');
  const deviceSelect = document.getElementById('camera-device');
  const filePicker = document.getElementById('camera-file');
  const uploadFile = document.getElementById('camera-upload-file');
  const uploadForm = document.getElementById('camera-upload-form');
  let stream = null;
  let chosenFile = null;
  let captureMode = false;

  function setMessage(text, kind = '') {
    message.textContent = text;
    message.className = 'camera-message' + (kind ? ' is-' + kind : '');
  }
  function stopCamera() {
    if (stream) stream.getTracks().forEach(track => track.stop());
    stream = null;
    video.srcObject = null;
    captureButton.disabled = true;
    deviceSelect.disabled = true;
  }
  async function listCameras() {
    if (!navigator.mediaDevices?.enumerateDevices) return;
    try {
      const selected = deviceSelect.value;
      const devices = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput');
      deviceSelect.replaceChildren();
      devices.forEach((device, index) => {
        const option = document.createElement('option');
        option.value = device.deviceId;
        option.textContent = device.label || `Camera ${index + 1}`;
        deviceSelect.appendChild(option);
      });
      if (selected && devices.some(d => d.deviceId === selected)) deviceSelect.value = selected;
      deviceSelect.disabled = devices.length < 2;
    } catch (_) { deviceSelect.disabled = true; }
  }
  async function openCamera() {
    if (!window.isSecureContext) {
      setMessage('Camera access needs HTTPS or localhost. You can still choose an image below.', 'error');
      return;
    }
    if (!navigator.mediaDevices?.getUserMedia) {
      setMessage('This browser does not support direct camera access. Choose an image below instead.', 'error');
      return;
    }
    stopCamera();
    try {
      const selected = deviceSelect.value;
      const videoConstraints = selected ? { deviceId: { exact: selected } } : { facingMode: { ideal: 'environment' } };
      stream = await navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false });
      video.srcObject = stream;
      video.hidden = false;
      preview.hidden = true;
      placeholder.hidden = true;
      await video.play();
      captureButton.disabled = false;
      deviceSelect.disabled = false;
      await listCameras();
      setMessage('Camera is ready. Capture a photo when you are ready.', 'success');
    } catch (error) {
      stopCamera();
      video.hidden = true;
      placeholder.hidden = false;
      if (error?.name === 'NotAllowedError' || error?.name === 'PermissionDeniedError') setMessage('Camera permission was denied. Allow camera access in your browser, or choose an image below.', 'error');
      else if (error?.name === 'NotFoundError' || error?.name === 'DevicesNotFoundError') setMessage('No available camera was found. Choose an image below instead.', 'error');
      else if (error?.name === 'NotReadableError' || error?.name === 'TrackStartError') setMessage('The camera is busy or unavailable. Close other apps using it, then try again or choose an image.', 'error');
      else setMessage('Could not open the camera. Check browser permissions and try an image upload if needed.', 'error');
    }
  }
  function setPhoto(file, fromCamera) {
    chosenFile = file;
    captureMode = fromCamera;
    preview.src = URL.createObjectURL(file);
    preview.hidden = false;
    video.hidden = true;
    placeholder.hidden = true;
    retakeButton.hidden = false;
    confirmButton.disabled = false;
    setMessage(fromCamera ? 'Photo captured. Review it, retake it, or confirm to save it to Documents.' : 'Image selected. Review it, then confirm to save it to Documents.', 'success');
  }
  openButton.addEventListener('click', openCamera);
  deviceSelect.addEventListener('change', openCamera);
  captureButton.addEventListener('click', () => {
    if (!stream || !video.videoWidth || !video.videoHeight) return;
    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    canvas.getContext('2d').drawImage(video, 0, 0);
    canvas.toBlob(blob => {
      if (!blob) { setMessage('The browser could not capture this photo. Try again or choose an image.', 'error'); return; }
      const now = new Date();
      const stamp = [now.getFullYear(), String(now.getMonth() + 1).padStart(2, '0'), String(now.getDate()).padStart(2, '0'), '-', String(now.getHours()).padStart(2, '0'), String(now.getMinutes()).padStart(2, '0'), String(now.getSeconds()).padStart(2, '0')].join('');
      setPhoto(new File([blob], `camera-${stamp}.jpg`, { type: 'image/jpeg' }), true);
      stopCamera();
    }, 'image/jpeg', 0.92);
  });
  filePicker.addEventListener('change', () => {
    const file = filePicker.files?.[0];
    if (!file) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) { setMessage('Choose a valid JPG, PNG, or WebP image.', 'error'); filePicker.value = ''; return; }
    stopCamera();
    setPhoto(file, false);
  });
  retakeButton.addEventListener('click', () => {
    chosenFile = null;
    preview.removeAttribute('src');
    preview.hidden = true;
    retakeButton.hidden = true;
    confirmButton.disabled = true;
    filePicker.value = '';
    if (captureMode) openCamera();
    else { placeholder.hidden = false; setMessage('Choose Open Camera to take another photo or select an image below.'); }
  });
  confirmButton.addEventListener('click', () => {
    if (!chosenFile) return;
    try {
      const transfer = new DataTransfer();
      transfer.items.add(chosenFile);
      uploadFile.files = transfer.files;
      confirmButton.disabled = true;
      setMessage('Saving through ECHO’s secure document upload…');
      uploadForm.submit();
    } catch (_) {
      setMessage('This browser could not prepare the image for upload. Choose the image again and retry.', 'error');
      confirmButton.disabled = false;
    }
  });
  window.addEventListener('pagehide', stopCamera);
})();
