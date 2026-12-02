// Convierte la salida del extractor en data/balotario.json para el simulador.
import fs from "fs";
import path from "path";

const [, , outDir, proyecto] = process.argv;
const data = JSON.parse(fs.readFileSync(path.join(outDir, "balotarios.json"), "utf8"));

const TEMAS = [
  [/Tránsito y Manual|Dispositivos de Control/i, "Reglamento de Tránsito y señalización"],
  [/Obligaciones/i, "Obligaciones del conductor"],
  [/Vehículos/i, "Reglamento Nacional de Vehículos"],
  [/Licencias/i, "Sistema de licencias de conducir"],
  [/Mecánica/i, "Mecánica para la conducción"],
  [/transporte/i, "Regulación del transporte"],
  [/peligrosas/i, "Mercancías peligrosas"],
  [/Inspección/i, "Inspección técnica vehicular"],
  [/Seguros|Responsabilidad|Accidentes de Tránsito/i, "SOAT y responsabilidad civil"],
  [/Placa/i, "Placa única de rodaje"],
  [/Auxilios/i, "Primeros auxilios"],
  [/eficiente/i, "Conducción eficiente"],
];
const tema = (t, parte) => (TEMAS.find(([re]) => re.test(t)) || [, parte === 2 ? "Materias específicas" : "Materias generales"])[1];

const CATS = {
  "A-I":    { clase: "A", nombre: "A-I",    veh: "Vehículos M1, M2 y N1", desc: "Licencia particular: automóviles, camionetas, station wagon y similares." },
  "A-IIa":  { clase: "A", nombre: "A-IIa",  veh: "Vehículos M1 – servicio de transporte", desc: "Taxis, ambulancias y transporte de pasajeros en vehículos M1." },
  "A-IIb":  { clase: "A", nombre: "A-IIb",  veh: "Vehículos M2, M3 y N2", desc: "Microbuses, minibuses y camiones medianos." },
  "A-IIIa": { clase: "A", nombre: "A-IIIa", veh: "Vehículos M3 > 6 t", desc: "Ómnibus urbanos e interprovinciales." },
  "A-IIIb": { clase: "A", nombre: "A-IIIb", veh: "Vehículos N3", desc: "Camiones pesados, tractocamiones y remolques." },
  "A-IIIc": { clase: "A", nombre: "A-IIIc", veh: "Vehículos M3 y N3", desc: "Todos los vehículos de pasajeros y de carga pesada." },
  "B-IIa":  { clase: "B", nombre: "B-IIa",  veh: "Vehículos L1 y L2", desc: "Bicimotos y ciclomotores." },
  "B-IIb":  { clase: "B", nombre: "B-IIb",  veh: "Vehículos L3 y L4", desc: "Motocicletas, con o sin sidecar." },
  "B-IIc":  { clase: "B", nombre: "B-IIc",  veh: "Vehículos L5", desc: "Mototaxis y trimotos." },
};
// Cuántas preguntas se eligen de cada parte (según las instrucciones de cada balotario)
const ELEGIR = { "A-I": [40], "B-IIa": [20], "B-IIb": [20] };

// Corrección cruzada: B-IIa tiene algunos cortes de página mal extraídos; si B-IIb y B-IIc
// coinciden en la misma pregunta (parte general), se usa esa versión.
{
  const norm = (q) => (q.q + "|" + q.opts.join("|") + "|" + q.resp).toLowerCase().replace(/[^a-záéíóúñ0-9|]/g, "");
  const find = (c, n) => data[c].find((q) => q.parte === 1 && q.n === n);
  data["B-IIa"] = data["B-IIa"].map((a) => {
    if (a.parte !== 1) return a;
    const b = find("B-IIb", a.n), c = find("B-IIc", a.n);
    if (b && c && norm(b) === norm(c) && norm(a) !== norm(b)) {
      console.log("corregida B-IIa #" + a.n + " con B-IIb/B-IIc");
      return { ...b, cat: "B-IIa", tema: a.tema };
    }
    return a;
  });
}

const preguntas = [];
const idx = new Map();
const imgsUsadas = new Set();
const omitidas = [];
const cats = {};

for (const [cat, qs] of Object.entries(data)) {
  const partes = [[], []];
  for (const q of qs) {
    const n = q.opts.length;
    const opts = q.opts.map((o, i) => ({ t: o, img: q.img["a" + (i + 1)] || [] }));
    while (opts.length && !opts[opts.length - 1].t && !opts[opts.length - 1].img.length) opts.pop();
    const a = q.resp ? "abcd".indexOf(q.resp) : -1;
    if (a < 0 || a >= opts.length || (!q.q && !(q.img.q || []).length) || opts.some((o) => !o.t && !o.img.length)) {
      omitidas.push(`${cat} parte ${q.parte} #${q.n}: ${q.q.slice(0, 70)} (resp="${q.resp}")`);
      continue;
    }
    const item = {
      q: q.q || "¿Qué representa la siguiente imagen?",
      o: opts.map((o) => o.t),
      a,
      t: tema(q.tema, q.parte),
    };
    if ((q.img.q || []).length) item.qi = q.img.q;
    if (opts.some((o) => o.img.length)) item.oi = opts.map((o) => o.img);
    if (q.fund) item.f = q.fund;
    // misma pregunta aunque cambien tildes, mayúsculas, espacios o puntuación entre PDFs
    const plano = (s) => s.normalize("NFD").replace(/\p{M}/gu, "").toLowerCase().replace(/[^a-z0-9]/g, "");
    const key = JSON.stringify([plano(item.q), item.o.map(plano), item.a, item.qi, item.oi]);
    let id = idx.get(key);
    if (id === undefined) { id = preguntas.length; preguntas.push(item); idx.set(key, id); }
    [...(item.qi || []), ...(item.oi || []).flat()].forEach((f) => imgsUsadas.add(f));
    partes[q.parte - 1].push(id);
  }
  const p = partes.filter((x) => x.length);
  cats[cat] = { ...CATS[cat], partes: p, elegir: ELEGIR[cat] || p.map(() => 20) };
}

const orden = ["A-I", "A-IIa", "A-IIb", "A-IIIa", "A-IIIb", "A-IIIc", "B-IIa", "B-IIb", "B-IIc"];
const out = {
  fuente: "Balotarios oficiales del MTC – gob.pe/institucion/mtc/informes-publicaciones/1928110",
  categorias: orden.map((id) => ({ id, ...cats[id] })),
  preguntas,
};
// Va en data/ (protegido): solo se entrega a usuarios con sesión vía api/balotario.php
fs.mkdirSync(path.join(proyecto, "data"), { recursive: true });
fs.writeFileSync(path.join(proyecto, "data", "balotario.json"), JSON.stringify(out));

const dst = path.join(proyecto, "data", "img"); // protegido: se sirve por api/img.php
fs.mkdirSync(dst, { recursive: true });
for (const f of imgsUsadas) fs.copyFileSync(path.join(outDir, "img", f), path.join(dst, f));

console.log("preguntas únicas:", preguntas.length, "imágenes:", imgsUsadas.size);
for (const c of out.categorias) console.log(c.id, "partes:", c.partes.map((p) => p.length).join(" + "), "elegir:", c.elegir.join(" + "));
console.log("omitidas:", omitidas.length); omitidas.forEach((o) => console.log("  ", o));
console.log("temas:", [...new Set(preguntas.map((p) => p.t))].join(" | "));
