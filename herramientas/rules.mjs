import { getDocument, OPS, Util } from "pdfjs-dist/legacy/build/pdf.mjs";
import fs from "fs";
export async function reglas(page) {
  const vp = page.getViewport({ scale: 1 });
  const ops = await page.getOperatorList();
  let ctm = [1, 0, 0, 1, 0, 0]; const st = []; const segs = [];
  const add = (x1, y1, x2, y2) => {
    const m = Util.transform(vp.transform, ctm);
    const a = Util.applyTransform([x1, y1], m), b = Util.applyTransform([x2, y2], m);
    segs.push({ x1: Math.min(a[0], b[0]), x2: Math.max(a[0], b[0]), y1: Math.min(a[1], b[1]), y2: Math.max(a[1], b[1]) });
  };
  ops.fnArray.forEach((fn, i) => {
    const a = ops.argsArray[i];
    if (fn === OPS.save) st.push(ctm);
    else if (fn === OPS.restore) ctm = st.pop() || ctm;
    else if (fn === OPS.transform) ctm = Util.transform(ctm, a);
    else if (fn === OPS.constructPath) {
      const [sub, args] = a; let k = 0, cx = 0, cy = 0;
      for (const op of sub) {
        if (op === OPS.rectangle) { const [x, y, w, h] = args.slice(k, k + 4); k += 4; add(x, y, x + w, y + h); }
        else if (op === OPS.moveTo) { cx = args[k++]; cy = args[k++]; }
        else if (op === OPS.lineTo) { const x = args[k++], y = args[k++]; add(cx, cy, x, y); cx = x; cy = y; }
        else if (op === OPS.curveTo) k += 6; else if (op === OPS.curveTo2 || op === OPS.curveTo3) k += 4;
      }
    }
  });
  // segmentos horizontales finos
  const hs = segs.filter((s) => s.y2 - s.y1 < 2.5 && s.x2 - s.x1 > 15);
  const by = {};
  for (const s of hs) { const y = Math.round((s.y1 + s.y2) / 2); by[y] = (by[y] || 0) + (s.x2 - s.x1); }
  const ys = Object.entries(by).filter(([, w]) => w > 250).map(([y]) => +y).sort((a, b) => a - b);
  return ys.filter((y, i) => i === 0 || y - ys[i - 1] > 2);
}
if (process.argv[1] && process.argv[1].endsWith("rules.mjs")) {
  const doc = await getDocument({ data: new Uint8Array(fs.readFileSync(process.argv[2])), verbosity: 0 }).promise;
  console.log((await reglas(await doc.getPage(+process.argv[3]))).join(" "));
}
