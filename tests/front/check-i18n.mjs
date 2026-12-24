// Langues du site : chaque texte français affiché a sa traduction dans chaque catalogue public/js/i18n/<code>.js.
// Sans argument : contrôle (code 1 au moindre écart). Avec --manquants <code> : les textes à traduire, en JSON.
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { join, sep } from 'node:path';
import vm from 'node:vm';

const read = (path) => readFileSync(path, 'utf8');
const walk = (dir, ext) => readdirSync(dir).flatMap((e) => {
  const p = join(dir, e);
  return statSync(p).isDirectory() ? walk(p, ext) : p.endsWith(ext) ? [p.split(sep).join('/')] : [];
});

const context = vm.createContext({});
vm.runInContext(read('public/js/core/i18n.js'), context);
const run = (code) => vm.runInContext(code, context);
const { walkPage, markNumbers, parseMarked } = run('({ walkPage, markNumbers, parseMarked })');

/* index.html, réduit à ce que lit walkPage() : le fichier est écrit à la main, bien formé. */
const VOID_TAGS = new Set(['br', 'hr', 'img', 'input', 'link', 'meta']);
const ENTITIES = { amp: '&', lt: '<', gt: '>', quot: '"', nbsp: '\u00a0' };
const decode = (s) => s.replace(/&(\w+);/g, (all, name) => ENTITIES[name] ?? all);
function parseHtml(html) {
  const root = { nodeType: 1, localName: '#root', childNodes: [], getAttribute: () => null };
  const open = [root];
  for (const [piece, close, tag, attrs, selfClosed] of
    html.matchAll(/<!--[\s\S]*?-->|<!DOCTYPE[^>]*>|<\/([\w-]+)\s*>|<([\w-]+)((?:\s+[^\s=>/]+(?:="[^"]*")?)*)\s*(\/?)>|[^<]+/gi)) {
    const here = open[open.length - 1];
    if (piece.startsWith('<!')) continue;
    if (close) {
      if (here.localName !== close.toLowerCase()) throw new Error(`index.html : </${close}> ferme <${here.localName}>`);
      open.pop();
    } else if (tag) {
      const found = Object.fromEntries([...attrs.matchAll(/([^\s=]+)(?:="([^"]*)")?/g)].map((m) => [m[1], decode(m[2] ?? '')]));
      const el = { nodeType: 1, localName: tag.toLowerCase(), childNodes: [], getAttribute: (name) => found[name] ?? null };
      here.childNodes.push(el);
      if (!selfClosed && !VOID_TAGS.has(el.localName)) open.push(el);
    } else here.childNodes.push({ nodeType: 3, nodeValue: decode(piece) });
  }
  if (open.length !== 1) throw new Error('index.html : <' + open.at(-1).localName + '> jamais fermé');
  return root;
}

/* Textes de la page et des scripts : texte → premier endroit où il paraît. */
const wanted = new Map();
const want = (text, where) => { if (!wanted.has(text)) wanted.set(text, where); };

walkPage(parseHtml(read('public/index.html')), (s) => want(s.key, 'index.html'), (el, name, value) => want(value, `index.html (${name})`));

const errors = [];
const literal = String.raw`'(?:[^'\\]|\\.)*'`;
const unquote = (s) => vm.runInNewContext(s);
for (const file of walk('public/js', '.js')) {
  if (file.startsWith('public/js/i18n/') || file === 'public/js/core/i18n.js') continue;
  const js = read(file);
  for (const m of js.matchAll(/\b(tx|txn)\((?!\))/g)) {
    const args = js.slice(m.index + m[0].length);
    const found = m[1] === 'tx' ? new RegExp(`^(${literal})`).exec(args) : new RegExp(`^[^']*?, (${literal}), (${literal})`).exec(args);
    if (found) found.slice(1).forEach((s) => want(unquote(s), file));
    else if (!/^(value|key)\b/.test(args)) errors.push(`${file} : ${m[1]}(${args.slice(0, 40)}… : le texte doit être écrit entre apostrophes`);
  }
}

/* Textes du serveur montrés à l'utilisateur : messages de ces exceptions, écrits sur place ou dans une constante ;
   relecture d'une leçon ; phrases du journal d'administration. */
const server = new Map();
const SHOWN = /(?:new \\?(?:[\w\\]*\\)?(?:Validation|Conflict|Forbidden|NotFound|TooManyRequests|Http)Exception\(|JsonResponse::error\(|onlinePlayerColor\(\$\w+, |\$fail\((?:\$where \. )?|\$(?:errors|warnings)\[\] = |JournalLine::of\()(?:\d+, )?/g;
const phpLiteral = new RegExp(`^(?:${literal}|"(?:[^"\\\\]|\\\\.)*")`);

/* L'expression PHP au début de code, comme un texte à trous : 'Étape ' . ($i + 1) . " : $why" → « Étape {0} : {1} ».
   null si elle n'a aucun texte à elle. */
function phpText(code) {
  let text = '', holes = 0, own = false, at = 0;
  for (;;) {
    const found = phpLiteral.exec(code.slice(at));
    if (found) {
      own = true;
      text += unquote(found[0].startsWith('"') ? found[0].replace(/\{\$[^}]+\}|\$\w+/g, () => `{${holes++}}`) : found[0]);
      at += found[0].length;
    } else {
      text += `{${holes++}}`;
      for (let depth = 0; at < code.length; at++) {
        if (code[at] === "'") { at += phpLiteral.exec(code.slice(at))[0].length - 1; continue; }
        if ('([{'.includes(code[at])) depth++;
        else if (')]}'.includes(code[at]) && depth-- === 0) break;
        else if (depth === 0 && (',;'.includes(code[at]) || code.startsWith(' . ', at))) break;
      }
    }
    if (!code.startsWith(' . ', at)) return own && !/^ [?=]/.test(code.slice(at)) ? text : null;
    at += 3;
  }
}

for (const file of [...walk('src', '.php'), ...walk('api', '.php')]) {
  const php = read(file);
  if (!php.match(SHOWN)) continue;
  /* Une constante qui se lit comme une phrase est un message, qu'elle soit levée ici ou passée en argument. */
  for (const [, text] of php.matchAll(new RegExp(`const \\w+ = (${literal});`, 'g'))) {
    if (/^'\p{Lu}.* .*\.'$/u.test(text)) server.set(unquote(text), file);
  }
  for (const m of php.matchAll(SHOWN)) {
    const text = phpText(php.slice(m.index + m[0].length));
    if (text) server.set(text, file);
    else if (m[0].startsWith('JournalLine')) errors.push(`${file} : JournalLine::of() : la phrase doit être écrite en toutes lettres`);
  }
  /* Une phrase du journal collée à la main échapperait à la traduction. */
  for (const [, args] of php.matchAll(/journal->record\(\$\w+->id, ([^\n]*)/g)) {
    if (/^['"]/.test(args)) errors.push(`${file} : journal->record(${args.slice(0, 40)}… : la phrase passe par JournalLine::of()`);
  }
}

const show = (s) => JSON.stringify(s.length > 90 ? s.slice(0, 90) + '…' : s);
const [, , option, only] = process.argv;
let count = 0;
for (const code of run('Object.keys(LANGS).filter(c => c !== SOURCE_LANG)')) {
  if (option === '--manquants' && code !== only) continue;
  const file = `public/js/i18n/${code}.js`;
  const catalog = { words: {}, server: {} };
  if (existsSync(file)) vm.runInNewContext(read(file), { defineCatalog: (c, words, messages) => Object.assign(catalog, { code: c, words, server: messages }) });
  const missing = (texts, words) => [...texts.keys()].filter((text) => !Object.hasOwn(words, text));
  if (option === '--manquants') {
    console.log(JSON.stringify({ words: missing(wanted, catalog.words), server: missing(server, catalog.server) }, null, 1));
    process.exit(0);
  }
  if (catalog.code !== code) errors.push(`${file} : absent, ou déclaré pour une autre langue`);
  for (const [texts, words] of [[wanted, catalog.words], [server, catalog.server]]) {
    for (const text of missing(texts, words)) errors.push(`${file} : ${show(text)} n'est pas traduit (${texts.get(text)})`);
    for (const [text, translated] of Object.entries(words)) {
      if (texts === wanted && !texts.has(text)) errors.push(`${file} : ${show(text)} ne sert plus`);
      const holes = (s) => (s.match(/\{\w+\}/g) || []).sort().join('');
      if (holes(text) !== holes(translated)) errors.push(`${file} : ${show(text)} : les valeurs {…} diffèrent`);
      if (markNumbers(text) !== markNumbers(translated) || !parseMarked(translated)) errors.push(`${file} : ${show(text)} : les balises <n> diffèrent`);
      if (/["&]|<(?!\/?\d+\/?>)/.test(translated)) errors.push(`${file} : ${show(translated)} : ni guillemet droit, ni &, ni balise (le texte peut entrer dans du HTML)`);
    }
  }
  count += Object.keys(catalog.words).length + Object.keys(catalog.server).length;
}

if (errors.length) {
  console.error(errors.join('\n'));
  process.exit(1);
}
console.log(`langues OK : ${wanted.size} textes de la page, ${server.size} messages du serveur, ${count} traductions`);
