(() => {
  const root = document.getElementById('jeu-app');
  if (!root) return;

  const idPartie = parseInt(root.dataset.idPartie || '0', 10);
  const statutInitial = root.dataset.statut || 'en_attente';
  const hoteId = parseInt(root.dataset.hoteId || '0', 10);

  const chronoEl = document.getElementById('chrono');
  const chatBox = document.getElementById('chat-messages');
  const chatForm = document.getElementById('chat-form');
  const chatInput = document.getElementById('chat-input');
  const joueursEl = document.getElementById('liste-joueurs');

  if (chatBox) {
    chatBox.scrollTop = chatBox.scrollHeight;
  }

  let finTs = chronoEl ? parseInt(chronoEl.dataset.finTs || '0', 10) : 0;
  let restant = chronoEl ? parseInt(chronoEl.dataset.restant || '0', 10) : 0;
  let rechargementFait = false;

  function formaterChrono(sec) {
    const sClamped = Math.max(0, Math.floor(sec));
    const m = String(Math.floor(sClamped / 60)).padStart(2, '0');
    const s = String(sClamped % 60).padStart(2, '0');
    return `${m}:${s}`;
  }

  function tickChrono() {
    if (!chronoEl) return;
    if (finTs > 0) {
      const calcul = finTs - Math.floor(Date.now() / 1000);
      restant = calcul >= 0 ? calcul : Math.max(0, restant - 1);
    } else if (restant > 0) {
      restant--;
    }
    chronoEl.textContent = formaterChrono(restant);
    if (restant <= 0 && !rechargementFait) {
      rechargementFait = true;
      window.location.reload();
    }
  }

  if (chronoEl) {
    chronoEl.textContent = formaterChrono(restant);
    setInterval(tickChrono, 1000);
  }

  function renderChat(messages) {
    if (!chatBox) return;
    const enBas = chatBox.scrollHeight - chatBox.scrollTop <= chatBox.clientHeight + 30;
    chatBox.innerHTML = '';
    if (!messages.length) {
      const p = document.createElement('p');
      p.className = 'info';
      p.textContent = 'Aucun message pour l’instant.';
      chatBox.appendChild(p);
      return;
    }
    messages.forEach(msg => {
      const div = document.createElement('div');
      div.className = 'chat-ligne';

      const small = document.createElement('small');
      small.className = 'chat-heure';
      small.textContent = msg.heure || '';

      const strong = document.createElement('strong');
      strong.textContent = ` ${msg.auteur || ''} : `;

      const span = document.createElement('span');
      span.textContent = msg.texte || '';

      div.appendChild(small);
      div.appendChild(strong);
      div.appendChild(span);
      chatBox.appendChild(div);
    });
    if (enBas) {
      chatBox.scrollTop = chatBox.scrollHeight;
    }
  }

  function renderJoueurs(joueurs) {
    if (!joueursEl) return;
    joueursEl.innerHTML = '';
    joueurs.forEach(j => {
      const li = document.createElement('li');
      const span = document.createElement('span');
      span.textContent = j.pseudo + (Number(j.id_utilisateur) === hoteId ? ' (Hôte)' : '');
      const strong = document.createElement('strong');
      strong.textContent = `${j.score} pts`;
      li.appendChild(span);
      li.appendChild(strong);
      joueursEl.appendChild(li);
    });
  }

  if (chatForm) {
    chatForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const texte = chatInput.value.trim();
      if (!texte) return;
      const fd = new FormData(chatForm);
      fd.append('ajax', '1');
      chatInput.value = '';
      try {
        const res = await fetch(`jeu.php?id=${idPartie}`, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.ok && Array.isArray(data.chat)) {
          renderChat(data.chat);
        }
      } catch (_) {}
    });
  }

  setInterval(async () => {
    try {
      const res = await fetch(`jeu.php?id=${idPartie}&ajax=etat`);
      const data = await res.json();
      if (data.statut && data.statut !== statutInitial) {
        window.location.reload();
        return;
      }
      if (typeof data.fin_ts === 'number' && data.fin_ts > 0) {
        finTs = data.fin_ts;
      } else if (typeof data.restant === 'number' && finTs === 0) {
        restant = data.restant;
      }
      if (Array.isArray(data.joueurs)) {
        renderJoueurs(data.joueurs);
      }
      if (Array.isArray(data.chat)) {
        renderChat(data.chat);
      }
    } catch (_) {}
  }, 3000);
})();