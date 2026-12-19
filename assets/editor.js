/* Selbsttest: Fragen-Editor im WordPress-Backend. Arbeitet auf einer Kopie der Texte und schickt beim Speichern alles als JSON. */
(function () {
	const E = window.SC_EDIT;
	if (!E) return;
	const copy = (x) => JSON.parse(JSON.stringify(x));
	let D = copy(E.daten);
	const ORIG = copy(E.daten);
	const G = E.gruppen;
	const TYP = {
		knoepfe: 'Knöpfe nebeneinander (z. B. Ja / Nein)',
		wahl: 'Liste untereinander (eine Antwort)',
		karten: 'Karten (eine Antwort)',
		regler: 'Schieberegler',
		skala: 'Skala 1 bis 5',
		mehrfach: 'Kästchen (mehrere Antworten)',
		matrix: 'Matrix (Tabelle)'
	};
	const $ = (s, r) => (r || document).querySelector(s);
	const $$ = (s, r) => [...(r || document).querySelectorAll(s)];
	const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
	const isObj = (v) => v && typeof v === 'object' && !Array.isArray(v);
	const alle = (v) => (isObj(v) ? v.alle ?? '' : v ?? '');
	const priv = (v) => (isObj(v) ? v.privat ?? '' : '');
	const offen = new Set();
	let dirty = false;

	/* ---------- Werte lesen und schreiben über einen Pfad wie «fragen.3.frage» ---------- */
	function get(path) {
		return path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), D);
	}
	function set(path, val) {
		const k = path.split('.');
		const last = k.pop();
		const o = k.reduce((o, x) => (o[x] == null ? (o[x] = {}) : o[x]), D);
		if (val === undefined || val === '') delete o[last];
		else o[last] = val;
	}
	function setTeil(path, teil, val) {
		const v = get(path);
		const o = { alle: alle(v), privat: priv(v) };
		o[teil] = val;
		set(path, o.privat ? o : o.alle);
	}
	function changed() {
		dirty = true;
		const s = $('#sc-status');
		if (s) s.textContent = 'Ungespeicherte Änderungen';
	}

	/* ---------- Bausteine ---------- */
	const feld = (path, label, opt = {}) => {
		const v = get(path);
		const zwei = opt.zwei !== false;
		const tag = opt.lang ? 'textarea' : 'input';
		const inp = (teil, wert, ph) =>
			tag === 'textarea'
				? `<textarea rows="${opt.rows || 2}" data-p="${path}" data-t="${teil}" placeholder="${esc(ph)}">${esc(wert)}</textarea>`
				: `<input type="text" data-p="${path}" data-t="${teil}" value="${esc(wert)}" placeholder="${esc(ph)}">`;
		return `<div class="sc-f"><label>${esc(label)}</label>${inp('alle', alle(v), opt.ph || '')}${
			zwei ? `<details class="sc-priv" ${priv(v) ? 'open' : ''}><summary>Eigene Fassung für Privatpersonen</summary>${inp('privat', priv(v), 'Leer lassen = gleich wie oben')}</details>` : ''
		}${opt.hilfe ? `<p class="description">${esc(opt.hilfe)}</p>` : ''}</div>`;
	};
	const neueId = (liste, pre) => {
		let n = liste.length + 1;
		const ids = new Set(liste.map((a) => a.id));
		while (ids.has(pre + n)) n++;
		return pre + n;
	};
	const bereichName = (id) => (D.bereiche.find((b) => b.id === id) || {}).name || '';
	const istNeu = (qid, aid) => {
		const q = ORIG.fragen.find((x) => x.id === qid);
		if (!q) return true;
		return !(q.antworten || []).some((a) => a.id === aid);
	};

	/* ---------- Fragen ---------- */
	function renderFragen() {
		const box = $('#sc-fragen');
		const aktiv = D.fragen.map((q, i) => [q, i]).filter(([q]) => !q.archiviert);
		const arch = D.fragen.map((q, i) => [q, i]).filter(([q]) => q.archiviert);
		let h = `<p class="description">Klick auf eine Frage, um sie zu bearbeiten. Gelöschte Fragen verschwinden aus dem Test, bleiben aber für die Statistik im Archiv unten.</p><div class="sc-liste">`;
		aktiv.forEach(([q, i], n) => {
			const auf = offen.has(q.id);
			const fest = q.id === 'gruppe';
			h += `<div class="sc-q ${auf ? 'auf' : ''}" data-i="${i}">
				<div class="sc-qkopf">
					<button type="button" class="sc-qtitel" data-a="toggle" aria-expanded="${auf}"><span class="sc-nr">${n + 1}</span><span class="sc-qtext">${esc(alle(q.frage)) || '<em>Neue Frage</em>'}</span>
					<span class="sc-meta">${esc(TYP[q.typ] || q.typ)}${q.bereich ? ' · ' + esc(bereichName(q.bereich)) : ''}${q.nur ? ' · nur ' + q.nur.map((g) => G[g]).join(', ') : ''}${q.wenn ? ' · mit Bedingung' : ''}</span></button>
					<span class="sc-knoepfe">
						<button type="button" class="button" data-a="hoch" ${n === 0 || fest || (n === 1) ? 'disabled' : ''} aria-label="Nach oben">↑</button>
						<button type="button" class="button" data-a="runter" ${n === aktiv.length - 1 || fest ? 'disabled' : ''} aria-label="Nach unten">↓</button>
						<button type="button" class="button sc-weg" data-a="loeschen" ${fest ? 'disabled' : ''}>Löschen</button>
					</span>
				</div>
				${auf ? frageForm(q, i) : ''}
			</div>`;
		});
		h += `</div><p><button type="button" class="button button-secondary" data-a="neu">+ Neue Frage hinzufügen</button></p>`;
		if (arch.length) {
			h += `<details class="sc-archiv"><summary>Archiv: ${arch.length} gelöschte Fragen</summary>${arch
				.map(([q, i]) => `<div class="sc-arow" data-i="${i}"><span>${esc(alle(q.frage))}</span> <button type="button" class="button" data-a="zurueck">Wiederherstellen</button></div>`)
				.join('')}</details>`;
		}
		box.innerHTML = h;
	}

	function frageForm(q, i) {
		const p = `fragen.${i}`;
		const fest = q.id === 'gruppe';
		let h = `<div class="sc-qform">`;
		h += feld(`${p}.frage`, 'Frage', { lang: true });
		h += `<div class="sc-zwei">`;
		h += `<div class="sc-f"><label>Fragetyp</label><select data-s="${p}.typ" ${fest ? 'disabled' : ''}>${Object.entries(TYP)
			.map(([k, l]) => `<option value="${k}" ${q.typ === k ? 'selected' : ''}>${esc(l)}</option>`)
			.join('')}</select></div>`;
		h += `<div class="sc-f"><label>Bereich (für die Ampel)</label><select data-s="${p}.bereich" ${fest ? 'disabled' : ''}><option value="">kein Bereich, gibt keine Punkte</option>${D.bereiche
			.map((b) => `<option value="${b.id}" ${q.bereich === b.id ? 'selected' : ''}>${esc(b.name)}</option>`)
			.join('')}</select></div>`;
		h += `</div>`;
		if (!fest) {
			h += `<div class="sc-f"><label>Für wen erscheint die Frage?</label><div class="sc-chips">${Object.entries(G)
				.map(([k, l]) => `<label><input type="checkbox" data-nur="${i}" value="${k}" ${!q.nur || q.nur.includes(k) ? 'checked' : ''}> ${esc(l)}</label>`)
				.join('')}</div></div>`;
		}
		h += feld(`${p}.hilfe`, 'Hilfetext unter der Frage (freiwillig)');
		h += feld(`${p}.erklaerung`, 'Erklärung hinter dem Fragezeichen (freiwillig)', { lang: true, rows: 3 });

		if (q.typ === 'matrix') {
			h += `<div class="sc-hinweis">Zeilen und Spalten einer Matrix bearbeitest du im <a href="#experte" data-tab-link="experte">Expertenmodus</a>. Dort findest du diese Frage unter der Kennung <code>${esc(q.id)}</code>.</div>`;
		} else if (q.typ === 'skala') {
			h += `<div class="sc-zwei">${feld(`${p}.enden.0`, 'Beschriftung bei 1', { zwei: false })}${feld(`${p}.enden.1`, 'Beschriftung bei 5', { zwei: false })}</div>`;
		} else {
			h += antwortenForm(q, i);
		}
		if (q.typ === 'mehrfach') {
			h += `<div class="sc-zwei">${feld(`${p}.keine`, 'Zusätzliches Kästchen «keine davon» (freiwillig)', { zwei: false })}
			<div class="sc-f"><label>Wie werden die Punkte berechnet?</label><select data-s="${p}.wertung">
				<option value="" ${!q.wertung ? 'selected' : ''}>Anteil der angekreuzten Kästchen</option>
				<option value="max" ${q.wertung === 'max' ? 'selected' : ''}>Punkte der besten angekreuzten Antwort</option>
				<option value="mix" ${q.wertung === 'mix' ? 'selected' : ''}>Mittel aus bester und schlechtester Antwort</option>
			</select></div></div>`;
		}
		if (q.bereich && !fest) {
			h += `<div class="sc-zwei"><div class="sc-f"><label>Gewicht innerhalb des Bereichs</label><input type="number" step="0.1" min="0.1" max="5" data-n="${p}.gewicht" value="${esc(q.gewicht ?? 1)}"><p class="description">1 = normal, 2 = doppelt so wichtig.</p></div>
			${feld(`${p}.tipp`, '«Besser:»-Hinweis in der Auswertung (freiwillig)', { hilfe: 'Leer lassen = die Antwort mit vollen Punkten wird angezeigt.' })}</div>`;
		}
		if (!fest) h += bedingungForm(q, i);
		h += `<p class="description sc-id">Kennung: <code>${esc(q.id)}</code></p></div>`;
		return h;
	}

	function antwortenForm(q, i) {
		const liste = q.antworten || [];
		const punkte = !!q.bereich && !q.ohnePunkte;
		let h = `<div class="sc-f"><label>Antworten${q.typ === 'regler' ? ' (von der besten zur schlechtesten)' : ''}</label><table class="sc-ant"><thead><tr><th>Text</th><th>Eigene Fassung Privat</th>${punkte ? '<th title="0 = schlecht, 1 = sehr gut">Punkte</th>' : ''}<th></th></tr></thead><tbody>`;
		const aktiv = liste.map((a, k) => [a, k]).filter(([a]) => !a.archiviert);
		aktiv.forEach(([a, k], n) => {
			const p = `fragen.${i}.antworten.${k}`;
			h += `<tr data-k="${k}">
				<td><input type="text" data-p="${p}.text" data-t="alle" value="${esc(alle(a.text))}"></td>
				<td><input type="text" data-p="${p}.text" data-t="privat" value="${esc(priv(a.text))}" placeholder="gleich"></td>
				${punkte ? `<td><input type="number" class="sc-pkt" min="0" max="1" step="0.05" data-n="${p}.punkte" value="${esc(a.punkte ?? '')}"></td>` : ''}
				<td class="sc-knoepfe"><button type="button" class="button" data-a="ahoch" ${n === 0 ? 'disabled' : ''} aria-label="Nach oben">↑</button><button type="button" class="button" data-a="arunter" ${n === aktiv.length - 1 ? 'disabled' : ''} aria-label="Nach unten">↓</button><button type="button" class="button sc-weg" data-a="aloeschen" aria-label="Antwort entfernen">✕</button></td>
			</tr>`;
		});
		h += `</tbody></table>${punkte ? '<p class="description">Punkte: 1 = sehr gut, 0.5 = halb, 0 = schlecht.</p>' : ''}<p><button type="button" class="button" data-a="aneu">+ Antwort</button></p>`;
		const arch = liste.filter((a) => a.archiviert);
		if (arch.length) h += `<p class="description">Nicht mehr verwendet (bleibt für die Statistik): ${arch.map((a) => esc(alle(a.text))).join(', ')}</p>`;
		return h + `</div>`;
	}

	function bedingungForm(q, i) {
		const w = q.wenn;
		if (w && w.gleich == null) {
			return `<div class="sc-f"><label>Bedingung</label><p>Spezialbedingung (bezieht sich auf «${esc(alle((D.fragen.find((x) => x.id === w.frage) || {}).frage))}»). Ändern im <a href="#experte" data-tab-link="experte">Expertenmodus</a>.</p><button type="button" class="button" data-a="wennweg">Bedingung entfernen</button></div>`;
		}
		const vorher = D.fragen.slice(0, i).filter((x) => !x.archiviert && x.antworten && ['knoepfe', 'wahl', 'karten', 'regler'].includes(x.typ));
		const ref = w ? D.fragen.find((x) => x.id === w.frage) : null;
		return `<div class="sc-f"><label>Nur zeigen, wenn …</label><div class="sc-zwei">
			<select data-wq="${i}"><option value="">(immer zeigen)</option>${vorher.map((x) => `<option value="${x.id}" ${w && w.frage === x.id ? 'selected' : ''}>${esc(alle(x.frage).slice(0, 70))}</option>`).join('')}</select>
			${ref ? `<select data-wa="${i}">${(ref.antworten || []).filter((a) => !a.archiviert).map((a) => `<option value="${a.id}" ${w.gleich === a.id ? 'selected' : ''}>= ${esc(alle(a.text))}</option>`).join('')}</select>` : '<span></span>'}
		</div></div>`;
	}

	/* ---------- Bereiche ---------- */
	function renderBereiche() {
		$('#sc-bereiche').innerHTML = D.bereiche
			.map((b, i) => {
				const p = `bereiche.${i}`;
				return `<div class="sc-q auf"><div class="sc-qform">
				<div class="sc-zwei">${feld(`${p}.name`, 'Name', { zwei: false })}
				<div class="sc-zwei"><div class="sc-f"><label>Gewicht im Gesamtscore</label><input type="number" step="0.1" min="0.1" max="5" data-n="${p}.gewicht" value="${esc(b.gewicht)}"></div>
				<div class="sc-f"><label>Wie leicht selbst lösbar?</label><input type="number" min="1" max="20" data-n="${p}.leicht" value="${esc(b.leicht)}"><p class="description">1 = am leichtesten</p></div></div></div>
				${feld(`${p}.schritt`, 'Erster Schritt (bei Rot und Gelb)', { zwei: false, lang: true })}
				${feld(`${p}.lob`, 'Lob (bei Grün)', { zwei: false })}
				<div class="sc-f"><label>Checkliste (ein Punkt pro Zeile)</label><textarea rows="6" data-cl="${i}">${esc((b.checkliste || []).join('\n'))}</textarea><p class="description">Die ersten zwei Punkte erscheinen auf der Ergebnisseite als «nächste zwei Schritte». Die ganze Liste gibt es im Bericht.</p></div>
				<div class="sc-f"><label>Links (einer pro Zeile: Titel | Adresse | Zielgruppen, optional)</label><textarea rows="4" data-ln="${i}" placeholder="BACS: Datensicherung | https://www.bacs.admin.ch/de/datensicherung">${esc((b.links || []).map((l) => [l.titel, l.url].concat(l.gruppen && l.gruppen.length ? [l.gruppen.join(', ')] : []).join(' | ')).join('\n'))}</textarea><p class="description">Erscheinen unter den Schritten und im Bericht. Zielgruppen leer lassen = für alle, sonst z. B. «firma, verein, institution». Höchstens 5 Links.</p></div>
			</div></div>`;
			})
			.join('');
	}

	/* ---------- Allgemeine Texte ---------- */
	function renderTexte() {
		const rows = [];
		Object.entries(D.text).forEach(([k, v]) => {
			if (isObj(v)) Object.keys(v).forEach((k2) => rows.push(`text.${k}.${k2}`));
			else rows.push(`text.${k}`);
		});
		$('#sc-texte').innerHTML = `<table class="widefat striped sc-ttab"><tbody>${rows
			.map((p) => {
				const v = get(p) ?? '';
				const lang = String(v).length > 70;
				return `<tr><th><code>${esc(p.slice(5))}</code></th><td>${lang ? `<textarea rows="3" data-p="${p}" data-t="roh">${esc(v)}</textarea>` : `<input type="text" data-p="${p}" data-t="roh" value="${esc(v)}">`}</td></tr>`;
			})
			.join('')}</tbody></table>`;
	}

	/* ---------- Expertenmodus ---------- */
	let cm = null;
	const codeText = () => (cm ? cm.codemirror.getValue() : $('#sc-code').value);
	const setCode = (t) => (cm ? cm.codemirror.setValue(t) : ($('#sc-code').value = t));
	function initCode() {
		if (E.code && window.wp && wp.codeEditor) {
			cm = wp.codeEditor.initialize($('#sc-code'), E.code);
			cm.codemirror.on('change', () => (codeGeaendert = true));
		} else $('#sc-code').addEventListener('input', () => (codeGeaendert = true));
	}
	let codeGeaendert = false;
	function codeUebernehmen() {
		if (!codeGeaendert) return true;
		try {
			D = JSON.parse(codeText());
			codeGeaendert = false;
			changed();
			return true;
		} catch (e) {
			alert('Im Expertenmodus ist ein Fehler: ' + e.message + '\n\nBitte zuerst korrigieren.');
			return false;
		}
	}

	/* ---------- Tabs ---------- */
	let tab = 'fragen';
	function zeige(t) {
		if (tab === 'experte' && t !== 'experte' && !codeUebernehmen()) return;
		tab = t;
		$$('#sc-tabs .nav-tab').forEach((a) => a.classList.toggle('nav-tab-active', a.dataset.tab === t));
		$$('[data-panel]').forEach((s) => (s.hidden = s.dataset.panel !== t));
		$('#sc-leiste').hidden = t === 'verlauf';
		if (t === 'fragen') renderFragen();
		if (t === 'bereiche') renderBereiche();
		if (t === 'texte') renderTexte();
		if (t === 'experte') {
			if (!cm && !$('#sc-code').dataset.init) {
				$('#sc-code').dataset.init = 1;
				initCode();
			}
			if (!codeGeaendert) setCode(E.entwurfOffen ? E.entwurf : JSON.stringify(D, null, 1));
			E.entwurfOffen = false;
			if (cm) setTimeout(() => cm.codemirror.refresh(), 0);
		}
		$('#sc-tab').value = t;
		history.replaceState(null, '', '#' + t);
	}
	document.addEventListener('click', (e) => {
		const t = e.target.closest('[data-tab],[data-tab-link]');
		if (t) {
			e.preventDefault();
			zeige(t.dataset.tab || t.dataset.tabLink);
		}
	});

	/* ---------- Eingaben ---------- */
	document.addEventListener('input', (e) => {
		const x = e.target;
		if (x.dataset.p) {
			if (x.dataset.t === 'roh') set(x.dataset.p, x.value);
			else if (/\.enden\.\d$/.test(x.dataset.p)) set(x.dataset.p, x.value);
			else setTeil(x.dataset.p, x.dataset.t, x.value);
			if (/^fragen\.\d+\.frage$/.test(x.dataset.p) && x.dataset.t === 'alle') {
				const s = x.closest('.sc-q')?.querySelector('.sc-qtext');
				if (s) s.textContent = x.value;
			}
			changed();
		} else if (x.dataset.n) {
			set(x.dataset.n, x.value === '' ? undefined : Number(x.value));
			changed();
		} else if (x.dataset.ln != null) {
			D.bereiche[+x.dataset.ln].links = x.value.split('\n').map((z) => z.split('|').map((t) => t.trim())).filter((t) => t[0] || t[1]).map((t) => {
				const l = { titel: t[0] || '', url: t[1] || '' };
				const g = (t[2] || '').toLowerCase().split(/[,\s]+/).filter(Boolean);
				if (g.length) l.gruppen = g;
				return l;
			});
			changed();
		} else if (x.dataset.cl != null) {
			D.bereiche[+x.dataset.cl].checkliste = x.value.split('\n').map((s) => s.trim()).filter(Boolean);
			changed();
		}
	});
	document.addEventListener('change', (e) => {
		const x = e.target;
		if (x.dataset.s) {
			const alt = get(x.dataset.s);
			set(x.dataset.s, x.value || undefined);
			if (x.dataset.s.endsWith('.typ')) typGewechselt(+x.dataset.s.split('.')[1], alt);
			changed();
			renderFragen();
		} else if (x.dataset.nur != null) {
			const i = +x.dataset.nur;
			const v = $$(`[data-nur="${i}"]:checked`).map((c) => c.value);
			if (!v.length) {
				x.checked = true;
				alert('Mindestens eine Gruppe muss ausgewählt sein.');
				return;
			}
			if (v.length === Object.keys(G).length) delete D.fragen[i].nur;
			else D.fragen[i].nur = v;
			changed();
			renderFragen();
		} else if (x.dataset.wq != null) {
			const q = D.fragen[+x.dataset.wq];
			if (!x.value) delete q.wenn;
			else {
				const ref = D.fragen.find((f) => f.id === x.value);
				q.wenn = { frage: x.value, gleich: ((ref.antworten || []).find((a) => !a.archiviert) || {}).id };
			}
			changed();
			renderFragen();
		} else if (x.dataset.wa != null) {
			D.fragen[+x.dataset.wa].wenn.gleich = x.value;
			changed();
		}
	});

	function typGewechselt(i, alt) {
		const q = D.fragen[i];
		if (q.typ === 'matrix' || q.typ === 'skala') {
			delete q.antworten;
			if (q.typ === 'skala') q.enden = q.enden || ['Gar nicht', 'Sehr'];
			if (q.typ === 'matrix') {
				q.zeilen = q.zeilen || [{ id: 'z1', text: 'Zeile 1' }, { id: 'z2', text: 'Zeile 2' }];
				q.spalten = q.spalten || [{ id: 's1', text: 'Ja', punkte: 1 }, { id: 's2', text: 'Nein', punkte: 0 }];
			}
		} else if (!q.antworten) {
			q.antworten = [{ id: 'a1', text: 'Ja', punkte: 1 }, { id: 'a2', text: 'Nein', punkte: 0 }];
		}
		if (alt !== q.typ && ORIG.fragen.some((f) => f.id === q.id)) {
			alert('Hinweis: Du hast den Fragetyp einer bestehenden Frage geändert. Bisherige Antworten in der Statistik passen danach eventuell nicht mehr. Wenn die Frage inhaltlich neu ist, lösche sie besser und lege eine neue an.');
		}
	}

	/* ---------- Knöpfe ---------- */
	document.addEventListener('click', (e) => {
		const b = e.target.closest('[data-a]');
		if (!b) return;
		const qEl = b.closest('[data-i]');
		const i = qEl ? +qEl.dataset.i : -1;
		const q = D.fragen[i];
		const a = b.dataset.a;
		const aktivIdx = () => D.fragen.map((f, k) => [f, k]).filter(([f]) => !f.archiviert).map(([, k]) => k);
		const tausch = (arr, x, y) => ([arr[x], arr[y]] = [arr[y], arr[x]]);
		if (a === 'toggle') {
			offen.has(q.id) ? offen.delete(q.id) : offen.add(q.id);
			renderFragen();
			return;
		}
		if (a === 'hoch' || a === 'runter') {
			const idx = aktivIdx();
			const p = idx.indexOf(i);
			const z = idx[p + (a === 'hoch' ? -1 : 1)];
			if (z == null || D.fragen[z].id === 'gruppe') return;
			tausch(D.fragen, i, z);
			if (bedingungKaputt()) {
				tausch(D.fragen, i, z);
				alert('Das geht nicht: Eine Frage mit Bedingung muss nach der Frage stehen, auf die sie sich bezieht.');
				return;
			}
			changed();
			renderFragen();
			return;
		}
		if (a === 'loeschen') {
			const abh = D.fragen.filter((f) => f.wenn && f.wenn.frage === q.id && !f.archiviert);
			if (abh.length && !confirm(`Achtung: ${abh.length} andere Frage(n) erscheinen nur abhängig von dieser Frage. Ihre Bedingung wird entfernt. Trotzdem löschen?`)) return;
			if (!abh.length && !confirm('Diese Frage löschen? Sie verschwindet aus dem Test, bleibt aber für die Statistik im Archiv.')) return;
			abh.forEach((f) => delete f.wenn);
			if (ORIG.fragen.some((f) => f.id === q.id)) q.archiviert = true;
			else D.fragen.splice(i, 1);
			changed();
			renderFragen();
			return;
		}
		if (a === 'zurueck') {
			delete D.fragen[+b.closest('[data-i]').dataset.i].archiviert;
			changed();
			renderFragen();
			return;
		}
		if (a === 'neu') {
			const id = 'f' + Date.now().toString(36);
			D.fragen.push({ id, typ: 'knoepfe', bereich: D.bereiche[0].id, frage: '', antworten: [{ id: 'a1', text: 'Ja', punkte: 1 }, { id: 'a2', text: 'Nein', punkte: 0 }, { id: 'a3', text: 'Weiss nicht', punkte: 0 }] });
			offen.add(id);
			changed();
			renderFragen();
			const last = $$('.sc-q').pop();
			last && last.scrollIntoView?.({ behavior: 'smooth', block: 'center' });
			last && last.querySelector('textarea')?.focus();
			return;
		}
		if (a === 'wennweg') {
			delete q.wenn;
			changed();
			renderFragen();
			return;
		}
		const row = b.closest('tr[data-k]');
		if (a === 'aneu') {
			q.antworten = q.antworten || [];
			q.antworten.push({ id: neueId(q.antworten, 'a'), text: 'Neue Antwort', punkte: q.bereich ? 0 : undefined });
			changed();
			renderFragen();
			return;
		}
		if (!row) return;
		const k = +row.dataset.k;
		const liste = q.antworten;
		if (a === 'ahoch' || a === 'arunter') {
			const idx = liste.map((x, n) => [x, n]).filter(([x]) => !x.archiviert).map(([, n]) => n);
			const p = idx.indexOf(k);
			const z = idx[p + (a === 'ahoch' ? -1 : 1)];
			if (z == null) return;
			tausch(liste, k, z);
			changed();
			renderFragen();
			return;
		}
		if (a === 'aloeschen') {
			if (liste.filter((x) => !x.archiviert).length <= 2) {
				alert('Eine Frage braucht mindestens zwei Antworten.');
				return;
			}
			const abh = D.fragen.filter((f) => f.wenn && f.wenn.frage === q.id && f.wenn.gleich === liste[k].id && !f.archiviert);
			if (abh.length) {
				alert('Diese Antwort wird in einer Bedingung einer anderen Frage verwendet. Ändere zuerst diese Bedingung.');
				return;
			}
			if (istNeu(q.id, liste[k].id)) liste.splice(k, 1);
			else liste[k].archiviert = true;
			changed();
			renderFragen();
		}
	});

	function bedingungKaputt() {
		const seen = new Set();
		for (const f of D.fragen) {
			if (f.wenn && !seen.has(f.wenn.frage)) return true;
			seen.add(f.id);
		}
		return false;
	}

	/* ---------- Saubermachen vor dem Speichern ---------- */
	function norm(v) {
		if (Array.isArray(v)) return v.map(norm);
		if (isObj(v)) {
			const keys = Object.keys(v);
			if (keys.length && keys.every((k) => ['alle', 'privat'].includes(k))) return v.privat ? { alle: v.alle ?? '', privat: v.privat } : v.alle ?? '';
			const o = {};
			for (const k of keys) if (v[k] !== undefined && v[k] !== '') o[k] = norm(v[k]);
			return o;
		}
		return v;
	}
	function punkteGeaendert() {
		const out = [];
		for (const q of D.fragen) {
			const o = ORIG.fragen.find((f) => f.id === q.id);
			if (!o) continue;
			for (const a of q.antworten || []) {
				const oa = (o.antworten || []).find((x) => x.id === a.id);
				if (oa && (oa.punkte ?? null) !== (a.punkte ?? null)) out.push(`«${alle(q.frage).slice(0, 50)}»: ${alle(a.text)} ${oa.punkte ?? '–'} → ${a.punkte ?? '–'}`);
			}
		}
		return out;
	}
	$('#sc-form').addEventListener('submit', (e) => {
		if (tab === 'experte' && codeGeaendert) {
			$('#sc-json').value = codeText();
		} else {
			if (tab === 'experte' && !codeUebernehmen()) {
				e.preventDefault();
				return;
			}
			const leer = D.fragen.find((q) => !q.archiviert && !alle(q.frage).trim());
			if (leer) {
				e.preventDefault();
				alert('Eine Frage hat noch keinen Text. Bitte ergänzen oder löschen.');
				offen.add(leer.id);
				zeige('fragen');
				return;
			}
			const pk = punkteGeaendert();
			if (pk.length && !confirm('Du hast Punkte geändert:\n\n' + pk.join('\n') + '\n\nErgebnisse, die schon gespeichert sind, behalten ihre alten Punkte und sind mit neuen nicht mehr ganz vergleichbar. Trotzdem speichern?')) {
				e.preventDefault();
				return;
			}
			$('#sc-json').value = JSON.stringify(norm(D));
		}
		dirty = false;
	});
	window.addEventListener('beforeunload', (e) => {
		if (dirty) {
			e.preventDefault();
			e.returnValue = '';
		}
	});

	/* ---------- Start ---------- */
	if (E.entwurf) {
		E.entwurfOffen = true;
		codeGeaendert = true;
	}
	const start = (location.hash || '').slice(1);
	zeige(E.entwurf ? 'experte' : ['fragen', 'bereiche', 'texte', 'experte', 'verlauf'].includes(start) ? start : E.tab || 'fragen');
	if (E.entwurf && cm) cm.codemirror.setValue(E.entwurf);
})();
