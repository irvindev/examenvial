// La página trae solo las categorías y el estado del usuario; las preguntas se piden al servidor
// para cada intento autorizado (api/iniciar.php) o para el banco si la cuenta está habilitada (api/banco.php).
iniciarApp(JSON.parse(document.getElementById("datos-app").textContent));

function iniciarApp(D) {
  const $ = (s) => document.querySelector(s);
  const LETRAS = ["a", "b", "c", "d"];
  const APRUEBA = 35 / 40;          // proporción mínima para aprobar (35 de 40)
  const SEG_POR_PREGUNTA = 60;      // 1 minuto por pregunta
  const IMG = "api/img.php?f=";
  const UID = String(D.usuario.id); // el progreso se guarda por usuario
  const acceso = D.usuario;         // { acceso_total, usos_gratis_restantes }

  const CATS = D.categorias;
  const catPorId = (id) => CATS.find((c) => c.id === id);

  /* ---------- Servidor ---------- */
  async function api(url, opciones = {}) {
    const r = await fetch(url, {
      credentials: "same-origin",
      ...opciones,
      headers: { "Content-Type": "application/json", "X-CSRF-Token": D.csrf, ...(opciones.headers || {}) },
    });
    if (r.status === 401) { location.href = "login.php"; throw new Error("sin sesión"); }
    const data = await r.json().catch(() => ({}));
    if (r.status === 402) {
      // el acceso venció o se agotó la prueba mientras la página estaba abierta
      acceso.usos_gratis_restantes = 0;
      if (data.vencido) { acceso.vencido = true; acceso.acceso_total = false; }
      pintarAcceso();
      abrirPago(data.motivo);
      throw new Error("pago");
    }
    if (!r.ok) throw new Error(data.error || "Error del servidor (" + r.status + ")");
    return data;
  }

  /* ---------- Popups ---------- */
  function abrirModal(id) { const m = $("#" + id); m.hidden = false; m.querySelector("button, a")?.focus(); }
  function cerrarModales() { document.querySelectorAll(".modal").forEach((m) => (m.hidden = true)); }
  function abrirPago(motivo) {
    $("#pago-titulo").textContent = acceso.vencido ? "Tu acceso venció"
      : acceso.acceso_total ? "Renueva tu acceso"
      : acceso.usos_gratis_restantes === 0 ? "Ya usaste tu práctica gratuita" : "Habilita tu cuenta";
    $("#pago-motivo").textContent = motivo
      || (acceso.vencido ? `Tu acceso terminó el ${acceso.hasta}. Renuévalo para seguir practicando.`
      : acceso.acceso_total ? `Tu acceso vence el ${acceso.hasta}. Si renuevas ahora, el mes se suma a tu tiempo actual.`
      : "Para seguir practicando necesitas habilitar tu cuenta.");
    abrirModal("modal-pago");
  }
  document.querySelectorAll(".modal").forEach((m) => {
    m.addEventListener("click", (e) => { if (e.target === m || e.target.closest("[data-cerrar]")) cerrarModales(); });
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") cerrarModales(); });

  /* ---------- Estado del acceso ---------- */
  function pintarAcceso() {
    const b = $("#estado-acceso");
    b.className = "acceso-banner";
    const boton = (texto) => `<button class="btn btn--primary btn--sm" type="button">${texto}</button>`;
    if (acceso.admin) {
      b.classList.add("acceso-banner--ok");
      b.innerHTML = "<span>✅ <strong>Acceso completo</strong> (administrador).</span>";
    } else if (acceso.acceso_total) {
      const pronto = acceso.dias <= 5;
      b.classList.add(pronto ? "acceso-banner--lock" : "acceso-banner--ok");
      const quedan = acceso.dias <= 1 ? "vence hoy o mañana" : `quedan ${acceso.dias} días`;
      b.innerHTML = `<span>${pronto ? "⏳" : "✅"} <strong>Acceso completo</strong> hasta el <strong>${acceso.hasta}</strong> (${quedan}).</span>`
        + (pronto ? boton(`Renovar · S/ ${D.pago.precio}`) : "");
    } else if (acceso.vencido) {
      b.classList.add("acceso-banner--lock");
      b.innerHTML = `<span>🔒 Tu acceso venció el <strong>${acceso.hasta}</strong>.</span>` + boton(`Renovar 1 mes · S/ ${D.pago.precio}`);
    } else if (acceso.usos_gratis_restantes > 0) {
      b.classList.add("acceso-banner--free");
      b.innerHTML = `<span>🎁 Tienes <strong>${acceso.usos_gratis_restantes} práctica${acceso.usos_gratis_restantes > 1 ? "s" : ""} gratuita${acceso.usos_gratis_restantes > 1 ? "s" : ""}</strong>: un simulacro o una práctica en formato oficial.</span>`;
    } else {
      b.classList.add("acceso-banner--lock");
      b.innerHTML = `<span>🔒 Ya usaste tu práctica gratuita.</span>` + boton(`Habilitar 1 mes · S/ ${D.pago.precio}`);
    }
    b.querySelector("button")?.addEventListener("click", () => abrirPago());
  }

  let modo = "examen";
  let categoria = leer("facilito-cat", "A-I");
  let numOpcion = "oficial"; // opción de "Número de preguntas" elegida en la configuración
  if (!catPorId(categoria)) categoria = "A-I";
  let estado = null;
  let reloj = null;

  /* ---------- Utilidades ---------- */
  function leer(k, def) { try { const v = localStorage.getItem(k + ":" + UID); return v === null ? def : JSON.parse(v); } catch (_) { return def; } }
  function guardar(k, v) { try { localStorage.setItem(k + ":" + UID, JSON.stringify(v)); } catch (_) {} }
  function mezclar(arr) {
    const a = arr.slice();
    for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; }
    return a;
  }
  const el = (tag, cls, txt) => { const e = document.createElement(tag); if (cls) e.className = cls; if (txt != null) e.textContent = txt; return e; };
  function imagenes(files, cls) {
    const box = el("div", cls);
    (files || []).forEach((f) => { const i = el("img"); i.src = IMG + f; i.alt = "Imagen de la pregunta"; i.loading = "lazy"; box.appendChild(i); });
    return box;
  }
  const idsDe = (cat) => [...new Set(cat.partes.flat())];
  const minimoAprobar = (n) => Math.ceil(n * APRUEBA);

  // Preguntas falladas (para repasar)
  let fallos = new Set(leer("facilito-fallos", []));
  const guardarFallos = () => guardar("facilito-fallos", [...fallos]);

  /* ---------- Navegación ---------- */
  function ir(vista) {
    document.querySelectorAll(".view").forEach((v) => v.classList.remove("active"));
    $("#view-" + vista).classList.add("active");
    window.scrollTo({ top: 0, behavior: "smooth" });
    if (vista === "inicio") pintarHistorial();
    if (vista === "estudio") pintarEstudio(true);
    if (vista === "progreso") cargarProgreso();
  }

  document.addEventListener("click", (e) => {
    const t = e.target.closest("[data-go]");
    if (!t) return;
    e.preventDefault();
    if (t.dataset.go === "estudio" && !acceso.acceso_total) {
      abrirPago("El banco de preguntas completo es solo para cuentas habilitadas.");
      return;
    }
    if (estado && !estado.terminado) {
      // salir abandona el intento; en práctica se guardan las respuestas ya dadas
      detenerReloj();
      if (modo === "practica") enviarResultado(estado, true);
      estado = null;
    }
    if (t.dataset.cat) elegirCategoria(t.dataset.cat);
    if (t.dataset.mode) prepararConfig(t.dataset.mode);
    ir(t.dataset.go);
  });

  /* ---------- Configuración ---------- */
  function formatoOficial(c) {
    return c.partes.length > 1
      ? `${c.elegir[0]} de materias generales + ${c.elegir[1]} de materias específicas`
      : `${c.elegir[0]} preguntas`;
  }

  function prepararConfig(m) {
    modo = m;
    numOpcion = "oficial"; // cada vez que se entra, por defecto el formato oficial
    $("#config-title").textContent = m === "examen" ? "Simulacro de examen" : "Modo práctica";
    pintarSelectorCategoria();
  }

  function elegirCategoria(id) {
    categoria = id;
    guardar("facilito-cat", id);
    numOpcion = "oficial";
    pintarSelectorCategoria();
  }

  function pintarSelectorCategoria() {
    const cont = $("#cat-pick");
    cont.innerHTML = "";
    CATS.forEach((c, k) => {
      if (k > 0 && c.clase !== CATS[k - 1].clase) cont.appendChild(el("span", "sep"));
      const b = el("button", c.id === categoria ? "sel" : "", c.nombre);
      b.type = "button";
      b.addEventListener("click", () => elegirCategoria(c.id));
      cont.appendChild(b);
    });
    const c = catPorId(categoria);
    const total = c.elegir.reduce((a, b) => a + b, 0);
    $("#cat-desc").textContent = `${c.veh}. ${c.desc} Balotario: ${idsDe(c).length} preguntas.`;
    $("#config-desc").textContent = modo === "examen"
      ? `Formato oficial ${c.id}: ${formatoOficial(c)}. Tienes ${total} minutos y necesitas ${minimoAprobar(total)} de ${total} correctas para aprobar. Las respuestas se muestran al final.`
      : "Sin límite de tiempo. Cada respuesta se corrige al momento y se muestra su fundamento legal cuando el balotario lo indica.";

    $("#cfg-nota").textContent = acceso.acceso_total ? ""
      : acceso.usos_gratis_restantes > 0 ? "🎁 Este será tu intento gratuito. El balotario completo y el repaso de falladas requieren acceso completo."
      : `🔒 Ya usaste tu práctica gratuita. Habilita tu cuenta por S/ ${D.pago.precio} para seguir practicando.`;

    // opción de repasar errores de esta categoría
    const nFallos = acceso.acceso_total ? idsDe(c).filter((id) => fallos.has(id)).length : 0;
    // Sin acceso completo: solo formato oficial o práctica corta
    const opciones = [["oficial", "Formato oficial"], ["10", "10 preguntas"], ["20", "20 preguntas"]];
    if (acceso.acceso_total) opciones.push(["todas", "Todo el balotario"]);
    if (nFallos) opciones.push(["fallos", `Mis falladas (${nFallos})`]);
    if (!opciones.some(([v]) => v === numOpcion)) numOpcion = "oficial";
    const cont2 = $("#cfg-num");
    cont2.innerHTML = "";
    opciones.forEach(([v, txt]) => {
      const b = el("button", v === numOpcion ? "sel" : "", txt);
      b.type = "button";
      b.setAttribute("role", "radio");
      b.setAttribute("aria-checked", v === numOpcion);
      b.addEventListener("click", () => { numOpcion = v; pintarSelectorCategoria(); });
      cont2.appendChild(b);
    });
  }

  $("#btn-start").addEventListener("click", () => iniciar());
  $("#btn-retry").addEventListener("click", () => { prepararConfig(modo); ir("config"); });

  $("#btn-confirmar-gratis").addEventListener("click", () => { cerrarModales(); iniciar(true); });

  // extra: { opcion: "tema", tema } para un repaso lanzado desde "Mi progreso"
  async function iniciar(confirmado = false, extra = null) {
    if (!acceso.acceso_total) {
      if (acceso.usos_gratis_restantes <= 0) { abrirPago(); return; }
      if (!confirmado) { abrirModal("modal-gratis"); return; }
    }
    const c = catPorId(categoria);
    const opcion = extra?.opcion ?? numOpcion;
    const errorEl = extra ? $("#prog-error") : $("#cfg-error");
    const btn = $("#btn-start");
    btn.disabled = true;
    btn.textContent = "Cargando preguntas…";
    errorEl.textContent = "";
    let data;
    try {
      // El servidor elige las preguntas, descuenta el uso y entrega solo las de este intento
      data = await api("api/iniciar.php", {
        method: "POST",
        body: JSON.stringify({ cat: c.id, modo, opcion, tema: extra?.tema, fallos: opcion === "fallos" ? [...fallos] : [] }),
      });
    } catch (err) {
      if (err.message !== "pago" && err.message !== "sin sesión") errorEl.textContent = err.message;
      return;
    } finally {
      btn.disabled = false;
      btn.textContent = "Comenzar";
    }
    if (data.usos_gratis_restantes !== null && data.usos_gratis_restantes !== undefined) {
      acceso.usos_gratis_restantes = data.usos_gratis_restantes;
      pintarAcceso();
    }
    const preguntas = data.preguntas;
    const n = preguntas.length;
    estado = { preguntas, resp: Array(n).fill(null), i: 0, terminado: false, restante: n * SEG_POR_PREGUNTA, cat: c.id, practicaId: data.practica_id };
    const etiqueta = { oficial: "", todas: " · balotario completo", fallos: " · repaso de falladas", tema: " · repaso: " + (extra?.tema || "") }[opcion];
    $("#exam-cat").textContent = c.id + (etiqueta ?? " · práctica corta");
    $("#exam-timer").style.display = modo === "examen" ? "" : "none";
    if (modo === "examen") iniciarReloj();
    pintarGrid();
    pintarPregunta();
    ir("examen");
  }

  /* ---------- Reloj ---------- */
  function iniciarReloj() {
    detenerReloj();
    actualizarReloj();
    reloj = setInterval(() => {
      estado.restante--;
      actualizarReloj();
      if (estado.restante <= 0) terminar();
    }, 1000);
  }
  function detenerReloj() { clearInterval(reloj); reloj = null; }
  function actualizarReloj() {
    const s = Math.max(0, estado.restante);
    const t = $("#exam-timer");
    t.textContent = `${String(Math.floor(s / 60)).padStart(2, "0")}:${String(s % 60).padStart(2, "0")}`;
    t.classList.toggle("warn", s <= 60);
  }

  /* ---------- Pregunta ---------- */
  function pintarPregunta() {
    const { preguntas, resp, i } = estado;
    const p = preguntas[i];
    const total = preguntas.length;
    $("#exam-progress").textContent = `Pregunta ${i + 1} de ${total}`;
    $("#exam-bar").style.width = `${((i + 1) / total) * 100}%`;
    const qi = $("#q-img");
    qi.innerHTML = "";
    if (p.qi) qi.appendChild(imagenes(p.qi, "q-imgs"));
    $("#q-text").textContent = p.q;
    $("#q-tema").textContent = p.t;
    const fb = $("#q-feedback");
    fb.innerHTML = "";

    const cont = $("#q-options");
    cont.innerHTML = "";
    const respondida = resp[i] !== null;
    const corregir = modo === "practica" && respondida;

    p.o.forEach((txt, k) => {
      const b = el("button", "opt");
      b.appendChild(el("span", "opt__l", LETRAS[k]));
      const body = el("span", "opt__body");
      if (p.oi && p.oi[k] && p.oi[k].length) body.appendChild(imagenes(p.oi[k], "opt-imgs"));
      if (txt) body.appendChild(el("span", "", txt));
      b.appendChild(body);
      if (corregir) {
        b.disabled = true;
        if (k === p.a) b.classList.add("ok");
        else if (k === resp[i]) b.classList.add("bad");
      } else if (resp[i] === k) b.classList.add("sel");
      b.addEventListener("click", () => responder(k));
      cont.appendChild(b);
    });

    if (corregir) {
      const ok = resp[i] === p.a;
      fb.appendChild(el("strong", "", ok ? "✅ ¡Correcto! " : `❌ Incorrecto. La respuesta correcta es la ${LETRAS[p.a]}). `));
      if (p.f) fb.appendChild(el("span", "", "Fundamento: " + p.f));
    }

    $("#btn-prev").disabled = i === 0;
    $("#btn-next").textContent = i === total - 1 ? "Ver resultado" : "Siguiente →";
    actualizarGrid();
  }

  function responder(k) {
    if (estado.terminado) return;
    if (modo === "practica" && estado.resp[estado.i] !== null) return;
    estado.resp[estado.i] = k;
    if (modo === "practica") registrarResultado(estado.preguntas[estado.i], k);
    pintarPregunta();
    if (modo === "examen" && estado.i < estado.preguntas.length - 1) {
      setTimeout(() => { if (estado && !estado.terminado) { estado.i++; pintarPregunta(); } }, 250);
    }
  }

  function registrarResultado(p, r) {
    if (r === p.a) fallos.delete(p.id); else fallos.add(p.id);
    guardarFallos();
  }

  $("#btn-prev").addEventListener("click", () => { if (estado.i > 0) { estado.i--; pintarPregunta(); } });
  $("#btn-next").addEventListener("click", () => {
    if (estado.i < estado.preguntas.length - 1) { estado.i++; pintarPregunta(); } else terminar();
  });
  $("#btn-finish").addEventListener("click", terminar);

  /* ---------- Rejilla de navegación ---------- */
  function pintarGrid() {
    const g = $("#grid-nav");
    g.innerHTML = "";
    estado.preguntas.forEach((_, k) => {
      const b = el("button", "", k + 1);
      b.addEventListener("click", () => { estado.i = k; pintarPregunta(); });
      g.appendChild(b);
    });
  }
  function actualizarGrid() {
    [...$("#grid-nav").children].forEach((b, k) => {
      const r = estado.resp[k];
      b.className = "";
      if (r !== null) {
        if (modo === "practica") b.classList.add(r === estado.preguntas[k].a ? "ok" : "bad");
        else b.classList.add("done");
      }
      if (k === estado.i) b.classList.add("cur");
    });
  }

  /* ---------- Resultado ---------- */
  function terminar() {
    if (!estado || estado.terminado) return;
    estado.terminado = true;
    detenerReloj();
    const { preguntas, resp } = estado;
    if (modo === "examen") preguntas.forEach((p, k) => { if (resp[k] !== null) registrarResultado(p, resp[k]); else fallos.add(p.id); });
    guardarFallos();
    enviarResultado(estado, false);

    const total = preguntas.length;
    const buenas = preguntas.filter((p, k) => resp[k] === p.a).length;
    const sinResp = resp.filter((r) => r === null).length;
    const min = minimoAprobar(total);
    const aprobado = buenas >= min;

    $("#res-badge").textContent = aprobado ? "🎉" : "📘";
    $("#res-title").textContent = aprobado ? "¡Aprobado!" : "Aún no apruebas, ¡sigue practicando!";
    $("#res-score").textContent = `${buenas} / ${total}`;
    $("#res-score").style.color = aprobado ? "var(--ok)" : "var(--bad)";
    $("#res-detail").textContent =
      `Categoría ${estado.cat} · ${Math.round((buenas / total) * 100)} % de aciertos · ${total - buenas - sinResp} incorrectas · ${sinResp} sin responder. ` +
      `Para aprobar necesitas al menos ${min} correctas.`;

    const rev = $("#res-review");
    rev.innerHTML = "";
    // primero las incorrectas
    const orden = preguntas.map((p, k) => k).sort((x, y) => (resp[x] === preguntas[x].a) - (resp[y] === preguntas[y].a));
    orden.forEach((k) => rev.appendChild(tarjetaRevision(preguntas[k], resp[k], k + 1)));

    guardarHistorial({ fecha: new Date().toLocaleDateString("es-PE"), buenas, total, modo, cat: estado.cat });
    ir("resultado");
  }

  function tarjetaRevision(p, r, num) {
    const ok = r === p.a;
    const d = el("div", "review" + (ok ? "" : " bad"));
    d.appendChild(el("h4", "", `${num}. ${p.q}`));
    if (p.qi) d.appendChild(imagenes(p.qi, "q-imgs q-imgs--sm"));
    const txtOpt = (k) => `${LETRAS[k]}) ${p.o[k] || "(imagen)"}`;
    if (!ok) d.appendChild(el("p", "yours", "Tu respuesta: " + (r === null ? "Sin responder" : txtOpt(r))));
    d.appendChild(el("p", "right", "Respuesta correcta: " + txtOpt(p.a)));
    if (p.oi && p.oi[p.a] && p.oi[p.a].length) d.appendChild(imagenes(p.oi[p.a], "opt-imgs"));
    if (p.f) d.appendChild(el("p", "why", "Fundamento: " + p.f));
    return d;
  }

  /* ---------- Resultados al servidor ---------- */
  function enviarResultado(e, abandonado) {
    if (!e || !e.practicaId || e.enviado) return;
    if (abandonado && !e.resp.some((r) => r !== null)) return;
    e.enviado = true;
    const respuestas = {};
    e.preguntas.forEach((p, k) => (respuestas[p.id] = e.resp[k]));
    api("api/resultado.php", { method: "POST", body: JSON.stringify({ practica_id: e.practicaId, respuestas, abandonado }) })
      .catch(() => {}); // si falla, solo se pierde este punto del progreso
  }

  /* ---------- Mi progreso ---------- */
  const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  const pct = (x) => Math.round(x * 100);
  let progCat = "";

  $("#prog-cat").addEventListener("change", (e) => cargarProgreso(e.target.value));

  async function cargarProgreso(cat = progCat) {
    $("#prog-error").textContent = "";
    let d;
    try {
      d = await api("api/progreso.php?cat=" + encodeURIComponent(cat || ""));
    } catch (err) {
      if (err.message !== "pago" && err.message !== "sin sesión") $("#prog-contenido").innerHTML = `<p class="muted">${esc(err.message)}</p>`;
      return;
    }
    progCat = d.estimacion.cat;
    const usadas = new Set(d.categorias_usadas);
    $("#prog-cat").innerHTML = CATS.map((c) =>
      `<option value="${c.id}" ${c.id === progCat ? "selected" : ""}>${c.id}${usadas.has(c.id) ? " · practicada" : ""}</option>`).join("");
    pintarProgreso(d);
  }

  function estadoProbabilidad(p) {
    if (p >= 0.7) return { clase: "ok", icono: "✅", texto: "Listo para el examen" };
    if (p >= 0.4) return { clase: "warn", icono: "⚠️", texto: "Vas por buen camino" };
    return { clase: "bad", icono: "⛔", texto: "Necesitas practicar más" };
  }

  function pintarProgreso(d) {
    const { acceso: a, intentos: it, estimacion: est } = d;

    // --- Fichas
    let accValor, accSub;
    if (a.admin) { accValor = "Ilimitado"; accSub = "Administrador"; }
    else if (a.total) { accValor = `${a.dias} día${a.dias === 1 ? "" : "s"}`; accSub = `hasta el ${esc(a.hasta)}`; }
    else if (a.vencido) { accValor = "Vencido"; accSub = `el ${esc(a.hasta)} · <a href="#" data-abrir-pago>Renovar</a>`; }
    else { accValor = a.gratis > 0 ? "Prueba gratis" : "Sin acceso"; accSub = a.gratis > 0 ? "1 intento disponible" : `<a href="#" data-abrir-pago>Activar 1 mes · S/ ${D.pago.precio}</a>`; }
    const sinTerminar = it.iniciados - it.terminados;
    const fichas = `
      <div class="kpis">
        <div class="kpi"><span class="kpi__label">Tiempo de acceso</span><strong class="kpi__valor">${accValor}</strong><span class="kpi__sub">${accSub}</span></div>
        <div class="kpi"><span class="kpi__label">Intentos realizados</span><strong class="kpi__valor">${it.terminados}</strong>
          <span class="kpi__sub">${it.simulacros} simulacro${it.simulacros === 1 ? "" : "s"} · ${it.aprobados} aprobado${it.aprobados === 1 ? "" : "s"}${sinTerminar ? ` · ${sinTerminar} sin terminar` : ""}</span></div>
        <div class="kpi"><span class="kpi__label">Promedio últimos 5 simulacros ${esc(est.cat)}</span><strong class="kpi__valor">${it.promedio_ultimos === null ? "—" : Math.round(it.promedio_ultimos) + " %"}</strong>
          <span class="kpi__sub">${it.mejor === null ? "Termina un simulacro para ver tu nota" : "Mejor nota: " + Math.round(it.mejor) + " %"}</span></div>
        <div class="kpi"><span class="kpi__label">Preguntas de ${esc(est.cat)} respondidas</span><strong class="kpi__valor">${est.respondidas}</strong>
          <span class="kpi__sub">${pct(est.cobertura)} % de las ${est.preguntas} del balotario</span></div>
      </div>`;

    // --- Probabilidad de aprobar
    const s = estadoProbabilidad(est.probabilidad);
    const probPct = pct(est.probabilidad);
    const prob = `
      <section class="panel prob">
        <h3>Probabilidad de aprobar el examen ${esc(est.cat)}</h3>
        ${est.suficiente ? `
          <div class="prob__cifra">${probPct}<small> %</small></div>
          <p class="estado estado--${s.clase}"><span aria-hidden="true">${s.icono}</span> ${s.texto}</p>
          <div class="medidor" role="img" aria-label="Probabilidad de aprobar ${probPct} por ciento">
            <div class="medidor__fill medidor__fill--${s.clase}" style="width:${probPct}%"></div>
          </div>
          <p class="muted prob__nota">Nota esperada: <strong>${est.nota_esperada} de ${est.n_examen}</strong> (necesitas ${est.minimo}).
            Calculado con tus últimas respuestas a ${est.respondidas} preguntas distintas de esta categoría.</p>`
        : `
          <div class="prob__cifra prob__cifra--vacia">—</div>
          <p class="muted">Responde al menos <strong>20 preguntas</strong> de ${esc(est.cat)} para estimar tu probabilidad (llevas ${est.respondidas}).
            ${est.respondidas ? `Estimación preliminar: ${probPct} %.` : ""}</p>`}
      </section>`;

    // --- Evolución de notas
    const evol = `
      <section class="panel evol">
        <h3>Tus notas en simulacros ${esc(est.cat)}</h3>
        <p class="muted evol__sub">Porcentaje de aciertos en cada simulacro terminado (últimos 30). La línea gris marca lo necesario para aprobar (35 de 40). Las prácticas y repasos cuentan para el dominio por tema.</p>
        ${d.serie.length ? `<div class="grafico" id="graf-notas"></div>
          <details class="tabla-datos"><summary>Ver como tabla</summary>
            <table class="tabla"><thead><tr><th>Fecha</th><th>Categoría</th><th>Aciertos</th><th>%</th></tr></thead><tbody>
            ${d.serie.slice().reverse().map((p) => `<tr><td>${esc(p.fecha_larga)}</td><td>${esc(p.cat)}</td><td>${p.correctas}/${p.total}</td><td>${Math.round(p.pct)} %</td></tr>`).join("")}
            </tbody></table></details>`
        : `<p class="vacio">Aún no terminas ningún simulacro. <a href="#" data-go="config" data-mode="examen">Haz un simulacro</a> para empezar a ver tu evolución.</p>`}
      </section>`;

    // --- Dominio por tema
    const temas = `
      <section class="panel">
        <h3>Dominio por tema · ${esc(est.cat)}</h3>
        <p class="muted evol__sub">Ordenados del más débil al más fuerte. La marca vertical indica el 87.5 % que exige el examen.</p>
        <div class="temas">
          ${est.temas.map((t) => {
            const v = pct(t.dominio);
            const debil = t.dominio < APRUEBA;
            return `<div class="tema-fila">
              <div class="tema-fila__nombre">${esc(t.tema)}<small>${t.respondidas ? `${t.aciertos} de ${t.respondidas} correctas` : "sin practicar"} · ${t.preguntas} preguntas</small></div>
              <div class="barra" title="${v} %"><div class="barra__fill" style="width:${v}%"></div><i class="barra__meta" style="left:${APRUEBA * 100}%"></i></div>
              <div class="tema-fila__valor">${t.respondidas ? v + " %" : "—"}${debil ? '<span class="tema-fila__aviso">⚠️ repasar</span>' : ""}</div>
            </div>`;
          }).join("")}
        </div>
      </section>`;

    // --- Recomendaciones
    const recs = d.recomendaciones;
    const tarjetaFallos = est.falladas ? `
          <article class="rec">
            <h4>Tus preguntas falladas</h4>
            <p class="muted">Tienes ${est.falladas} pregunta${est.falladas > 1 ? "s" : ""} de ${esc(est.cat)} que fallaste la última vez que te salieron.</p>
            <button class="btn btn--primary btn--sm" data-repasar-fallos>Repasar mis falladas</button>
          </article>` : "";
    const recom = `
      <section class="panel">
        <h3>Te recomendamos repasar</h3>
        ${recs.length || est.falladas ? `<div class="recs">${recs.map((r) => `
          <article class="rec">
            <h4>${esc(r.tema)}</h4>
            <p class="muted">${esc(r.motivo)}</p>
            <button class="btn btn--primary btn--sm" data-repasar="${esc(r.tema)}">Repasar este tema</button>
          </article>`).join("")}${tarjetaFallos}</div>
          <p class="muted rec__nota">Los repasos son prácticas sin tiempo: cada respuesta se corrige al momento y te muestra el fundamento.</p>`
        : `<p class="vacio">🎉 Dominas todos los temas de ${esc(est.cat)} por encima del 87.5 %. Sigue haciendo simulacros para mantenerte.</p>`}
      </section>`;

    $("#prog-contenido").innerHTML = fichas + `<div class="prog-grid">${prob}${evol}</div>` + recom + temas;
    if (d.serie.length) graficoNotas($("#graf-notas"), d.serie);
    document.querySelectorAll("#prog-contenido [data-abrir-pago]").forEach((x) => x.addEventListener("click", (e) => { e.preventDefault(); abrirPago(); }));
    document.querySelectorAll("#prog-contenido [data-repasar]").forEach((b) => b.addEventListener("click", () => repasarTema(est.cat, b.dataset.repasar)));
    $("#prog-contenido [data-repasar-fallos]")?.addEventListener("click", () => repasarTema(est.cat, null));
  }

  function repasarTema(cat, tema) {
    if (!acceso.acceso_total) { abrirPago("El repaso por temas es para cuentas con acceso completo."); return; }
    elegirCategoria(cat);
    modo = "practica";
    iniciar(true, tema ? { opcion: "tema", tema } : { opcion: "fallos" });
  }

  /** Línea de notas (%), una sola serie: sin leyenda; el título la nombra. Tooltip al pasar el mouse o con el teclado. */
  function graficoNotas(cont, serie) {
    const W = 640, H = 240, m = { l: 38, r: 44, t: 14, b: 28 };
    const iw = W - m.l - m.r, ih = H - m.t - m.b;
    const x = (i) => m.l + (serie.length === 1 ? iw / 2 : (i * iw) / (serie.length - 1));
    const y = (v) => m.t + ih - (v / 100) * ih;
    let svg = `<svg viewBox="0 0 ${W} ${H}" class="graf-svg" role="img" aria-label="Notas en simulacros, de ${serie[0].fecha} a ${serie.at(-1).fecha}">`;
    for (const v of [0, 25, 50, 75, 100]) {
      svg += `<line x1="${m.l}" x2="${W - m.r}" y1="${y(v)}" y2="${y(v)}" class="graf-grid"/>`
           + `<text x="${m.l - 8}" y="${y(v) + 4}" class="graf-eje" text-anchor="end">${v}</text>`;
    }
    // la meta se rotula a la izquierda para no chocar con el valor final, que va a la derecha
    svg += `<line x1="${m.l}" x2="${W - m.r}" y1="${y(87.5)}" y2="${y(87.5)}" class="graf-meta"/>`
         + `<text x="${m.l + 4}" y="${y(87.5) - 6}" class="graf-eje">Para aprobar: 35/40</text>`;
    if (serie.length > 1) svg += `<polyline class="graf-linea" points="${serie.map((p, i) => `${x(i)},${y(p.pct)}`).join(" ")}"/>`;
    serie.forEach((p, i) => { svg += `<circle cx="${x(i)}" cy="${y(p.pct)}" r="4.5" class="graf-punto"/>`; });
    const ult = serie.at(-1);
    svg += `<text x="${x(serie.length - 1) + 9}" y="${y(ult.pct) + 4}" class="graf-valor">${Math.round(ult.pct)} %</text>`;
    // eje X: fechas si cambian; si todo fue el mismo día, número de intento
    const mismoDia = serie[0].fecha === ult.fecha;
    const rot = (i) => (mismoDia ? `Simulacro ${i + 1}` : serie[i].fecha);
    svg += `<text x="${x(0)}" y="${H - 6}" class="graf-eje" text-anchor="${serie.length === 1 ? "middle" : "start"}">${rot(0)}</text>`;
    if (serie.length > 1) svg += `<text x="${x(serie.length - 1)}" y="${H - 6}" class="graf-eje" text-anchor="end">${rot(serie.length - 1)}</text>`;
    // zonas de captura más grandes que el punto, enfocables con el teclado
    serie.forEach((p, i) => {
      svg += `<circle cx="${x(i)}" cy="${y(p.pct)}" r="14" class="graf-hit" data-i="${i}" tabindex="0"
        aria-label="${esc(p.fecha_larga)}: ${p.correctas} de ${p.total}, ${Math.round(p.pct)} por ciento"/>`;
    });
    svg += `<line class="graf-cruz" y1="${m.t}" y2="${m.t + ih}" x1="0" x2="0" style="display:none"/></svg>`;
    cont.innerHTML = svg + '<div class="graf-tip" hidden></div>';

    const tip = cont.querySelector(".graf-tip"), cruz = cont.querySelector(".graf-cruz"), svgEl = cont.querySelector("svg");
    const mostrar = (i) => {
      const p = serie[i];
      const r = svgEl.getBoundingClientRect(), k = r.width / W;
      cruz.setAttribute("x1", x(i)); cruz.setAttribute("x2", x(i)); cruz.style.display = "";
      tip.innerHTML = `<strong>${Math.round(p.pct)} %</strong> · ${p.correctas}/${p.total}<br><span>Simulacro ${esc(p.cat)} · ${esc(p.fecha_larga)}</span>`;
      tip.hidden = false;
      const left = Math.min(Math.max(x(i) * k - tip.offsetWidth / 2, 0), r.width - tip.offsetWidth);
      tip.style.left = left + "px";
      tip.style.top = Math.max(0, y(p.pct) * k - tip.offsetHeight - 12) + "px";
    };
    const ocultar = () => { tip.hidden = true; cruz.style.display = "none"; };
    // en toda el área: se muestra el intento más cercano en horizontal (cruz + tooltip)
    svgEl.addEventListener("pointermove", (e) => {
      const r = svgEl.getBoundingClientRect(), px = ((e.clientX - r.left) / r.width) * W;
      let best = 0;
      serie.forEach((_, i) => { if (Math.abs(x(i) - px) < Math.abs(x(best) - px)) best = i; });
      mostrar(best);
    });
    svgEl.addEventListener("pointerleave", ocultar);
    cont.querySelectorAll(".graf-hit").forEach((h) => {
      h.addEventListener("focus", () => mostrar(+h.dataset.i));
      h.addEventListener("blur", ocultar);
    });
  }

  /* ---------- Historial ---------- */
  function guardarHistorial(item) {
    const h = leer("facilito-hist", []);
    h.unshift(item);
    guardar("facilito-hist", h.slice(0, 5));
  }
  function pintarHistorial() {
    const h = leer("facilito-hist", []);
    const box = $("#historial");
    box.innerHTML = "";
    if (!h.length) return;
    const ul = el("ul", "hist");
    const li0 = el("li"); li0.appendChild(el("strong", "", "Tus últimos intentos")); ul.appendChild(li0);
    h.forEach((x) => {
      const li = el("li");
      li.appendChild(el("span", "", `${x.fecha} · ${x.cat || ""} · ${x.modo === "examen" ? "Simulacro" : "Práctica"}`));
      li.appendChild(el("strong", "", `${x.buenas}/${x.total}`));
      ul.appendChild(li);
    });
    box.appendChild(ul);
  }

  /* ---------- Banco de preguntas ---------- */
  const POR_PAGINA = 30;
  let estudioLista = [], estudioMostradas = 0;

  const bancoCache = {}; // preguntas por categoría, pedidas al servidor una sola vez
  const P = {};

  async function pintarEstudio(reset) {
    const lista = $("#study-list");
    if (reset) {
      const c = catPorId($("#study-cat").value);
      if (!bancoCache[c.id]) {
        lista.innerHTML = '<p class="muted">Cargando preguntas…</p>';
        try {
          const data = await api("api/banco.php?cat=" + encodeURIComponent(c.id));
          data.preguntas.forEach((p) => (P[p.id] = p));
          bancoCache[c.id] = true;
        } catch (err) {
          lista.innerHTML = err.message === "pago" ? "" : `<p class="muted">${err.message}</p>`;
          if (err.message === "pago") ir("inicio");
          return;
        }
      }
      const f = $("#search").value.trim().toLowerCase();
      const parte = $("#study-parte").value;
      const ids = parte === "" ? idsDe(c) : (c.partes[+parte] || []);
      estudioLista = ids.filter((id) => {
        const p = P[id];
        return p && (!f || (p.q + " " + p.o.join(" ") + " " + (p.f || "") + " " + p.t).toLowerCase().includes(f));
      });
      estudioMostradas = 0;
      lista.innerHTML = "";
      $("#study-count").textContent = `${estudioLista.length} preguntas`;
    }
    $("#study-more")?.remove();
    estudioLista.slice(estudioMostradas, estudioMostradas + POR_PAGINA).forEach((id, k) => {
      const p = P[id];
      const d = el("details", "study");
      const s = el("summary", "", `${estudioMostradas + k + 1}. ${p.q}`);
      s.appendChild(el("span", "tema", p.t));
      d.appendChild(s);
      if (p.qi) d.appendChild(imagenes(p.qi, "q-imgs q-imgs--sm"));
      const ol = el("ol", "study-opts");
      p.o.forEach((o, i) => {
        const li = el("li", i === p.a ? "right" : "");
        li.appendChild(el("span", "", `${LETRAS[i]}) ${o}`));
        if (p.oi && p.oi[i] && p.oi[i].length) li.appendChild(imagenes(p.oi[i], "opt-imgs"));
        ol.appendChild(li);
      });
      d.appendChild(ol);
      if (p.f) d.appendChild(el("p", "muted", "Fundamento: " + p.f));
      lista.appendChild(d);
    });
    estudioMostradas += POR_PAGINA;
    if (!estudioLista.length) lista.innerHTML = `<p class="muted">No se encontraron preguntas.</p>`;
    else if (estudioMostradas < estudioLista.length) {
      const b = el("button", "btn btn--ghost btn--block", `Ver más (${estudioLista.length - estudioMostradas} restantes)`);
      b.id = "study-more";
      b.addEventListener("click", () => pintarEstudio(false));
      lista.after(b);
    }
  }
  $("#study-cat").innerHTML = CATS.map((c) => `<option value="${c.id}">Balotario ${c.id}</option>`).join("");
  $("#study-cat").value = categoria;
  $("#search").addEventListener("input", () => pintarEstudio(true));
  $("#study-cat").addEventListener("change", () => pintarEstudio(true));
  $("#study-parte").addEventListener("change", () => pintarEstudio(true));

  /* ---------- Inicio ---------- */
  function pintarCategoriasInicio() {
    $("#cats-home").innerHTML = CATS.map((c) => `
      <article class="cat-card" data-go="config" data-mode="examen" data-cat="${c.id}">
        <span class="cat-card__id">${c.nombre}</span>
        <span class="cat-card__clase ${c.clase === "B" ? "b" : ""}">Clase ${c.clase}</span>
        <p>${c.desc}</p>
        <p class="cat-card__meta">${idsDe(c).length} preguntas · ${formatoOficial(c)}</p>
      </article>`).join("");
  }

  /* ---------- Señales ---------- */
  function pintarSenales() {
    const grupos = [
      { t: "Reglamentarias", d: "Imponen obligaciones o prohibiciones. Por lo general son circulares con borde rojo.",
        s: [["pare", "PARE: detención obligatoria"], ["ceda", "Ceda el paso"], ["velocidad", "Velocidad máxima"], ["noAdelantar", "Prohibido adelantar"], ["noEstacionar", "Prohibido estacionar"]] },
      { t: "Preventivas", d: "Advierten de un peligro adelante. Tienen forma de rombo y fondo amarillo.",
        s: [["curva", "Curva a la derecha"], ["escolar", "Zona escolar"]] },
      { t: "Informativas", d: "Guían sobre destinos, distancias y servicios. Son rectangulares, de fondo verde o azul.",
        s: [["ruta", "Destinos y distancias"], ["hospital", "Hospital"], ["grifo", "Grifo / combustible"]] },
    ];
    $("#signs").innerHTML = grupos.map((g) => `
      <div class="sign-group"><h3>${g.t}</h3><p>${g.d}</p>
        ${g.s.map(([k, n]) => `<div class="sign">${SENAL[k]}<span>${n}</span></div>`).join("")}
      </div>`).join("");
  }

  pintarAcceso();
  pintarCategoriasInicio();
  prepararConfig("examen");
  pintarSenales();
  pintarHistorial();
}
