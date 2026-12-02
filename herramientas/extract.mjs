// Extrae las preguntas de los balotarios del MTC (tablas en PDF) a JSON,
// recortando las imágenes (señales) que aparecen en la pregunta o alternativas.
import { getDocument, OPS, Util } from "pdfjs-dist/legacy/build/pdf.mjs";
import { createCanvas } from "@napi-rs/canvas";
import fs from "fs";
import path from "path";
import crypto from "crypto";
import { reglas } from "./rules.mjs";

const [, , srcDir, outDir] = process.argv;
const imgDir = path.join(outDir, "img");
fs.mkdirSync(imgDir, { recursive: true });
const SCALE = 3;

// Inicio (x) de cada columna, según el formato del PDF
const COLS_A = { num: 0, tipo: 50, clase: 95, tema: 130, desc: 222, a1: 422, a2: 509, a3: 596, a4: 683, resp: 772 };
const COLS_B = { num: 0, tipo: 50, clase: 110, tema: 160, desc: 245, a1: 350, a2: 418, a3: 488, a4: 557, resp: 625, fund: 657 };

function colOf(x, cols) {
  let best = null;
  for (const [k, v] of Object.entries(cols)) if (x >= v - 2 && (best === null || v > cols[best])) best = k;
  return best;
}

function joinText(items) {
  items.sort((p, q) => p.y - q.y || p.x - q.x);
  const lines = [];
  for (const it of items) {
    const l = lines.find((l) => Math.abs(l.y - it.y) < 2.5);
    if (l) l.items.push(it); else lines.push({ y: it.y, items: [it] });
  }
  lines.sort((a, b) => a.y - b.y);
  return lines.map((l) => {
    l.items.sort((a, b) => a.x - b.x);
    let s = "", end = null;
    for (const it of l.items) {
      if (end !== null && it.x - end > 1.2 && !s.endsWith(" ") && !it.str.startsWith(" ")) s += " ";
      s += it.str; end = it.x2;
    }
    return s.trim();
  }).join(" ").replace(/\s+/g, " ").replace(/¿([^?¿]*)¿/g, "¿$1?").trim();
}

async function procesar(file) {
  const id = path.basename(file, ".pdf");
  const doc = await getDocument({ data: new Uint8Array(fs.readFileSync(file)), verbosity: 0 }).promise;
  const preguntas = [];
  let parte = 1;
  let cols = null, prevCols = null;
  const errores = [];

  for (let p = 1; p <= doc.numPages; p++) {
    const page = await doc.getPage(p);
    const vp = page.getViewport({ scale: 1 });
    prevCols = cols || (page.rotate ? COLS_B : COLS_A);
    const tc = await page.getTextContent();
    const items = [];
    for (const it of tc.items) {
      if (!it.str.trim()) continue;
      const t = it.transform;
      const n = Math.hypot(t[0], t[1]) || 1;
      const [x, y] = Util.applyTransform([t[4], t[5]], vp.transform);
      const [x2] = Util.applyTransform([t[4] + (it.width * t[0]) / n, t[5] + (it.width * t[1]) / n], vp.transform);
      items.push({ x, y, x2, str: it.str });
    }

    // Cabeceras de tabla: definen las columnas de las filas que siguen
    const heads = [];
    const respHeads = items.filter((i) => /^RESPUESTA$/.test(i.str.trim())).sort((a, b) => a.y - b.y);
    respHeads.forEach((r, ri) => {
      const row = items.filter((i) => Math.abs(i.y - r.y) < 6);
      const hy = Math.max(...row.map((i) => i.y)) + 4;
      const yEnd = ri + 1 < respHeads.length ? respHeads[ri + 1].y - 40 : vp.height;
      const sec = items.filter((i) => i.y > hy && i.y < yEnd);
      const hx = (re) => row.find((i) => re.test(i.str.trim()))?.x;
      // inicio de columna = x más frecuente del contenido en un rango
      const moda = (a, b, def) => {
        const f = {};
        for (const i of sec) { const x = Math.round(i.x); if (x > a && x <= b) f[x] = (f[x] || 0) + 1; }
        const best = Object.entries(f).sort((p, q) => q[1] - p[1])[0];
        return best && best[1] >= 2 ? +best[0] : def;
      };
      const L = { clase: hx(/^CLASE/), tema: hx(/^TEMA$/), desc: hx(/^DESCRIPCI/), resp: r.x, fund: hx(/^FUNDAMENTO/) };
      [1, 2, 3, 4].forEach((k) => (L["a" + k] = hx(new RegExp("^ALTERNATIVA " + k))));
      const c = { num: 0, tipo: 46 };
      c.clase = L.clase - 12;
      c.tema = moda(L.clase + 25, L.tema + 3, L.tema - 30);
      c.desc = moda(L.tema + 15, L.desc + 3, L.tema + 50);
      let prev = L.desc;
      [1, 2, 3, 4].forEach((k) => { if (L["a" + k]) { c["a" + k] = moda(prev + 15, L["a" + k] + 3, L["a" + k] - 17); prev = L["a" + k]; } });
      c.resp = L.resp - 4;
      if (L.fund) c.fund = moda(L.resp + 22, L.fund + 3, L.resp + 28);
      heads.push({ y: hy, cols: c });
    });
    if (heads.length) cols = heads[0].cols;
    const colsAt = (y) => { let c = prevCols; for (const h of heads) if (y > h.y) c = h.cols; return c; };
    const barreras = [0, ...heads.map((h) => h.y),
      ...items.filter((i) => /SEGUNDA PARTE|INSTRUCCI[ÓO]N/.test(i.str)).map((i) => i.y - 4), vp.height].sort((a, b) => a - b);
    const enHead = (y) => heads.some((h) => y <= h.y && y > h.y - 16);
    let topY = heads.length ? heads[0].y : 0;
    const segunda = items.find((i) => /SEGUNDA PARTE/.test(i.str));
    const parteY = segunda ? segunda.y : Infinity;

    // Imágenes (XObjects o franjas inline): se agrupan en rectángulos
    const ops = await page.getOperatorList();
    let ctm = [1, 0, 0, 1, 0, 0]; const st = []; const rects = [];
    ops.fnArray.forEach((fn, i) => {
      const a = ops.argsArray[i];
      if (fn === OPS.save) st.push(ctm);
      else if (fn === OPS.restore) ctm = st.pop() || ctm;
      else if (fn === OPS.transform) ctm = Util.transform(ctm, a);
      else if (fn === OPS.paintImageXObject || fn === OPS.paintInlineImageXObject) {
        const m = Util.transform(vp.transform, ctm);
        const p1 = Util.applyTransform([0, 0], m), p2 = Util.applyTransform([1, 1], m);
        rects.push({ x: Math.min(p1[0], p2[0]), y: Math.min(p1[1], p2[1]), x2: Math.max(p1[0], p2[0]), y2: Math.max(p1[1], p2[1]) });
      }
    });
    const merged = [];
    for (const r of rects) {
      const m = merged.find((g) => r.x <= g.x2 + 1.5 && r.x2 >= g.x - 1.5 && r.y <= g.y2 + 1.5 && r.y2 >= g.y - 1.5);
      if (m) { m.x = Math.min(m.x, r.x); m.y = Math.min(m.y, r.y); m.x2 = Math.max(m.x2, r.x2); m.y2 = Math.max(m.y2, r.y2); }
      else merged.push({ ...r });
    }
    // segunda pasada de fusión
    for (let i = 0; i < merged.length; i++) for (let j = merged.length - 1; j > i; j--) {
      const g = merged[i], r = merged[j];
      if (r.x <= g.x2 + 1.5 && r.x2 >= g.x - 1.5 && r.y <= g.y2 + 1.5 && r.y2 >= g.y - 1.5) {
        g.x = Math.min(g.x, r.x); g.y = Math.min(g.y, r.y); g.x2 = Math.max(g.x2, r.x2); g.y2 = Math.max(g.y2, r.y2); merged.splice(j, 1);
      }
    }
    const imgs = merged.filter((r) => r.x2 - r.x > 8 && r.y2 - r.y > 8 && r.y >= topY - 4);

    let canvas = null;
    if (imgs.length) {
      const v = page.getViewport({ scale: SCALE });
      canvas = createCanvas(Math.ceil(v.width), Math.ceil(v.height));
      const ctx = canvas.getContext("2d");
      ctx.fillStyle = "#fff"; ctx.fillRect(0, 0, canvas.width, canvas.height);
      await page.render({ canvasContext: ctx, viewport: v }).promise;
    }

    const lineas = await reglas(page);
    // Filas: números en la columna Nº
    const body = items.filter((i) => i.y > topY && !enHead(i.y) && !/SEGUNDA PARTE|INSTRUCCI[ÓO]N/.test(i.str));
    const nums = body.filter((i) => i.x < 48 && /^\d{1,3}$/.test(i.str.trim())).sort((a, b) => a.y - b.y);
    nums.forEach((nItem, k) => {
      const cols = colsAt(nItem.y);
      const lo = Math.max(...barreras.filter((b) => b < nItem.y));
      const hi = Math.min(...barreras.filter((b) => b > nItem.y));
      const rAbajo = lineas.filter((y) => y < nItem.y), rArriba = lineas.filter((y) => y > nItem.y);
      const y0 = Math.max(lo, rAbajo.length ? Math.max(...rAbajo) : (k === 0 ? lo : (nums[k - 1].y + nItem.y) / 2));
      const y1 = Math.min(hi, rArriba.length ? Math.min(...rArriba) : (k === nums.length - 1 ? hi : (nItem.y + nums[k + 1].y) / 2));
      const cells = {};
      for (const it of body) {
        if (it.y < y0 || it.y >= y1 || it === nItem) continue;
        const c = colOf(it.x, cols);
        (cells[c] ||= []).push(it);
      }
      // La respuesta es la letra suelta; cualquier otro texto en esa columna es fundamento
      if (cells.resp) {
        const letra = cells.resp.filter((i) => /^[a-dA-D]\)?\.?$/.test(i.str.trim()));
        const resto = cells.resp.filter((i) => !letra.includes(i));
        if (letra.length) { cells.resp = letra; if (resto.length) cells.fund = [...resto, ...(cells.fund || [])]; }
        else { cells.fund = [...cells.resp, ...(cells.fund || [])]; delete cells.resp; }
      }
      const txt = (c) => (cells[c] ? joinText(cells[c]) : "");
      const q = {
        cat: id, n: +nItem.str.trim(), parte: nItem.y > parteY ? 2 : parte,
        tipo: txt("tipo"), tema: txt("tema"), q: txt("desc"),
        opts: ["a1", "a2", "a3", "a4"].map((c, k) => {
          let s = txt(c);
          const m = s.match(new RegExp("(^|\\s)" + "abcd"[k] + "\\)\\s*"));
          if (m && m.index > 0 && m.index < 40) {
            // texto que pertenece a la fila anterior (se desbordó bajo la línea)
            const prev = preguntas[preguntas.length - 1];
            if (prev && prev.page === p) prev.opts[k] = (prev.opts[k] + " " + s.slice(0, m.index).trim()).trim();
            s = s.slice(m.index + m[0].length);
          }
          return s.replace(/^[a-d]\)\s*/i, "");
        }),
        respRaw: txt("resp"), resp: txt("resp").toLowerCase().replace(/[^a-d]/g, "").slice(0, 1),
        fund: txt("fund"), img: {}, page: p,
      };
      // Imágenes de esta fila
      for (const r of imgs) {
        const cy = (r.y + r.y2) / 2, cx = (r.x + r.x2) / 2;
        if (cy < y0 || cy >= y1) continue;
        const c = colOf(cx, cols);
        if (!["desc", "a1", "a2", "a3", "a4"].includes(c)) continue;
        const w = Math.round((r.x2 - r.x) * SCALE), h = Math.round((r.y2 - r.y) * SCALE);
        const out = createCanvas(w, h);
        out.getContext("2d").drawImage(canvas, Math.round(r.x * SCALE), Math.round(r.y * SCALE), w, h, 0, 0, w, h);
        const buf = out.toBuffer("image/png");
        const hash = crypto.createHash("md5").update(buf).digest("hex").slice(0, 12);
        const name = `${hash}.png`;
        if (!fs.existsSync(path.join(imgDir, name))) fs.writeFileSync(path.join(imgDir, name), buf);
        const key = c === "desc" ? "q" : c;
        (q.img[key] ||= []).push(name);
      }
      if (!q.q || !q.resp) errores.push(`${id} p${p} n${q.n}: q="${q.q.slice(0, 40)}" resp="${q.resp}"`);
      preguntas.push(q);
    });
    if (segunda) parte = 2;
    cols = heads.length ? heads[heads.length - 1].cols : prevCols;
  }
  return { id, preguntas, errores };
}

const res = {};
for (const f of fs.readdirSync(srcDir).filter((f) => f.endsWith(".pdf")).sort()) {
  const r = await procesar(path.join(srcDir, f));
  res[r.id] = r.preguntas;
  const p1 = r.preguntas.filter((q) => q.parte === 1).length;
  console.log(r.id, "preguntas:", r.preguntas.length, `(parte1 ${p1}, parte2 ${r.preguntas.length - p1})`, "con imagen:", r.preguntas.filter((q) => Object.keys(q.img).length).length, "errores:", r.errores.length);
  r.errores.slice(0, 8).forEach((e) => console.log("   ", e));
}
fs.writeFileSync(path.join(outDir, "balotarios.json"), JSON.stringify(res, null, 1));
