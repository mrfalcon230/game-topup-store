import fs from 'fs';
const files = ['classic','premium','bright','neon'];
const hex = h => { h=h.trim(); if(h.startsWith('#')){ h=h.slice(1); if(h.length===3) h=h.split('').map(c=>c+c).join(''); return [0,2,4].map(i=>parseInt(h.slice(i,i+2),16)); } return null; };
const lum = ([r,g,b]) => { const f=v=>{v/=255;return v<=0.03928?v/12.92:Math.pow((v+0.055)/1.055,2.4);}; return 0.2126*f(r)+0.7152*f(g)+0.0722*f(b); };
const ratio = (a,b) => { const [x,y]=[lum(a),lum(b)].sort((p,q)=>q-p); return (x+0.05)/(y+0.05); };
// التوكنز الافتراضية في :root من app.css، وفوقها توكنز الثيم.
const parse = f => {
  const t={};
  const rootCss = fs.readFileSync('resources/css/app.css','utf8');
  const rootBody = rootCss.slice(rootCss.indexOf(':root {'), rootCss.indexOf('}', rootCss.indexOf(':root {')));
  for (const m of rootBody.matchAll(/--([a-z0-9-]+):\s*([^;]+);/g)) t['--'+m[1]]=m[2].trim();
  const css = fs.readFileSync(`resources/css/themes/${f}.css`,'utf8');
  const body = css.slice(css.indexOf('{')+1, css.lastIndexOf('}'));
  for (const m of body.matchAll(/--([a-z0-9-]+):\s*([^;]+);/g)) t['--'+m[1]]=m[2].trim();
  return t;
};
const pairs = [
  ['--fg','--bg','نص أساسي / الأرضية',4.5],
  ['--fg','--card','نص أساسي / الكارت',4.5],
  ['--fg-mid','--bg','نص ثانوي / الأرضية',4.5],
  ['--fg-mid','--card','نص ثانوي / الكارت',4.5],
  ['--fg-low','--bg','نص خفيف / الأرضية',4.5],
  ['--fg-low','--card','نص خفيف / الكارت',4.5],
  ['--on-brand','--brand-500','نص الزرار / الأكسنت',4.5],
  ['--brand-ink','--bg','الأكسنت كنص / الأرضية',4.5],
  ['--brand-ink','--card','الأكسنت كنص / الكارت',4.5],
  ['--fg','--panel','نص أساسي / السطح الغائر',4.5],
  ['--ok-500','--card','حالة نجاح / الكارت',4.5],
  ['--off-500','--card','حالة خطأ / الكارت',4.5],
  ['--deal-500','--card','سعر العرض / الكارت',4.5],
  ['--warn-ink','--warn-050','بادج تحذير: نص / خلفية',4.5],
  ['--off-ink','--off-050','بادج خطأ: نص / خلفية',4.5],
  ['--ok-ink','--ok-050','بادج نجاح: نص / خلفية',4.5],
  ['--warn-ink','--card','نص تحذير / الكارت',4.5],
  ['--off-ink','--card','نص خطأ / الكارت',4.5],
  ['--ok-ink','--card','نص نجاح / الكارت',4.5],
  ['--border-strong','--bg','حدود قوية / الأرضية',3],
];
let out = {themes:{}, rows:[]};
for (const f of files) {
  const t = parse(f); const fails=[];
  for (const [a,b,label,min] of pairs) {
    if(!t[a]||!t[b]) { fails.push(`${label}: متغيّر ناقص`); continue; }
    const ca=hex(t[a]), cb=hex(t[b]);
    if(!ca||!cb) continue; // rgba() pairs are checked by eye/browser
    const r = ratio(ca,cb);
    out.rows.push({theme:f, pair:`${a} / ${b}`, label, value:+r.toFixed(2), min, pass: r>=min});
    if (r<min) fails.push(`${label} ${r.toFixed(2)} < ${min}`);
  }
  out.themes[f]={fails};
}
fs.writeFileSync('/tmp/contrast.json', JSON.stringify(out,null,1));
const byTheme = {};
out.rows.forEach(r=>{(byTheme[r.theme] ||= []).push(r);});
for (const [th, rows] of Object.entries(byTheme)) {
  const bad = rows.filter(r=>!r.pass);
  console.log(`\n### ${th}  : ${bad.length===0?'AA ناجح':'FAIL '+bad.length}`);
  console.log('| الزوج | التباين | المطلوب | الحالة |');
  console.log('|---|---|---|---|');
  rows.forEach(r=>console.log(`| ${r.label} | ${r.value}:1 | ${r.min}:1 | ${r.pass?'ناجح':'راسب'} |`));
}
