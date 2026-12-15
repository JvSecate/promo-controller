/* Image and video pickers with previews. */
(() => {
  const config = window.promoControllerMedia || {};
  const text = config.text || {};

  const formatBytes = (bytes) => {
    if (!bytes) return '';
    const mb = bytes / (1024 * 1024);
    return mb >= 1 ? `${mb.toFixed(1)} MB` : `${Math.round(bytes / 1024)} KB`;
  };

  const setWarning = (field, message) => {
    const warning = field.querySelector('[data-promoctl-media-warning]');
    warning.textContent = message || '';
    warning.hidden = !message;
  };

  const render = (field, attachment) => {
    const type = field.dataset.type;
    const input = field.querySelector('[data-promoctl-media-input]');
    const preview = field.querySelector('[data-promoctl-media-preview]');
    const info = field.querySelector('[data-promoctl-media-info]');
    const remove = field.querySelector('[data-promoctl-media-remove]');
    const maxBytes = Number(field.dataset.maxBytes || 0);

    preview.replaceChildren();
    setWarning(field, '');
    input.value = attachment ? attachment.id : '';
    remove.hidden = !attachment;
    field.classList.toggle('has-media', Boolean(attachment));

    if (!attachment) {
      const empty = document.createElement('span');
      empty.className = 'promoctl-media__empty';
      empty.textContent = text.empty || '';
      preview.appendChild(empty);
      info.textContent = '';
      return;
    }

    const details = [attachment.filename];
    if (attachment.width && attachment.height) details.push(`${attachment.width}×${attachment.height}`);
    if (attachment.length) details.push(attachment.length);
    if (attachment.filesize) details.push(formatBytes(attachment.filesize));
    info.textContent = details.filter(Boolean).join(' · ');

    if (type === 'video') {
      const video = document.createElement('video');
      video.src = attachment.url;
      video.muted = true;
      video.loop = true;
      video.playsInline = true;
      video.controls = true;
      video.preload = 'metadata';
      // The preview uses the same browser engine as visitors: if it cannot decode
      // the file here, visitors cannot play it either.
      video.addEventListener('error', () => { if (!field.dataset.mimes) setWarning(field, text.cannotPlay); });
      video.addEventListener('loadedmetadata', () => {
        if (!video.videoWidth && !field.dataset.mimes) setWarning(field, text.cannotPlay);
      });
      preview.appendChild(video);

      if (!field.dataset.mimes && attachment.mime && attachment.mime !== 'video/mp4') {
        setWarning(field, text.notMp4);
      }
    } else {
      const img = document.createElement('img');
      img.src = attachment.preview || attachment.url;
      img.alt = '';
      preview.appendChild(img);
    }

    if (maxBytes && attachment.filesize > maxBytes) {
      setWarning(field, (text.tooLarge || '%s').replace('%s', formatBytes(attachment.filesize)));
    }
  };

  const fromMediaModel = (model) => {
    const sizes = model.sizes || {};
    return {
      id: model.id,
      type: model.type,
      url: model.url,
      preview: (sizes.medium || sizes.large || {}).url || model.url,
      filename: model.filename,
      mime: model.mime,
      width: model.width || 0,
      height: model.height || 0,
      filesize: model.filesizeInBytes || 0,
      length: model.fileLength || '',
    };
  };

  document.querySelectorAll('[data-promoctl-media]').forEach((field) => {
    let attachment = null;
    try {
      attachment = field.dataset.attachment ? JSON.parse(field.dataset.attachment) : null;
    } catch (error) {
      attachment = null;
    }
    render(field, attachment);
  });

  document.addEventListener('click', (event) => {
    const field = event.target.closest('[data-promoctl-media]');
    if (!field) return;

    if (event.target.closest('[data-promoctl-media-remove]')) {
      event.preventDefault();
      render(field, null);
      return;
    }

    if (!event.target.closest('[data-promoctl-media-choose]') || !window.wp?.media) return;
    event.preventDefault();

    const isVideo = field.dataset.type === 'video';
    const frame = window.wp.media({
      title: isVideo ? text.chooseVideo : text.chooseImage,
      button: { text: text.use },
      library: { type: field.dataset.mimes ? field.dataset.mimes.split(',') : (isVideo ? (config.videoMimes || 'video') : 'image') },
      multiple: false,
    });

    frame.on('open', () => {
      const current = Number(field.querySelector('[data-promoctl-media-input]').value);
      if (current && window.wp.media.attachment) {
        const selected = window.wp.media.attachment(current);
        selected.fetch();
        frame.state().get('selection').reset([selected]);
      }
    });

    frame.on('select', () => {
      const model = frame.state().get('selection').first();
      if (model) render(field, fromMediaModel(model.toJSON()));
    });

    frame.open();
  });
})();
