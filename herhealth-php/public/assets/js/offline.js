/* HerHealth offline engine — answers Ask HerHealth on the phone when there is no internet.
   It is a line-by-line port of the server's deterministic layer (app/Safety.php, Retrieval, AskPipeline::decide)
   and uses only the downloaded library (/api/offline-pack): published, clinically approved articles and the active
   safety rules. Emergency, protection and crisis questions are escalated exactly as online. Nothing typed is sent
   or stored. Exposes window.HHOffline = { ensurePack, ask, packInfo }. */
(() => {
  "use strict";
  const SEVERITY = { GREEN: 0, AMBER: 1, PROTECTION: 2, MENTAL_HEALTH_CRISIS: 3, RED: 4 };
  const PATHWAY = { RED: "EMERGENCY", PROTECTION: "PROTECTION", MENTAL_HEALTH_CRISIS: "MENTAL_HEALTH_CRISIS" };
  const STOP = new Set(("a an the and or but if of to in on at for with by from as is are was were be been being it its this that these those you your yours i me my we our " +
    "they them their he she his her can could may might will would should do does did not no so than then there here what when where which who whom why how also very just more most some " +
    "any about into over under such only own same too have has had get got am im i'm want know tell please much many ok okay fine alright right thing things really yes make makes").split(" "));

  const normalize = (text) => String(text).toLowerCase().replace(/[‘’ʼ`]/g, "'").replace(/[^\p{L}\p{N}']+/gu, " ").trim().split(" ").filter(Boolean);

  function phraseMatches(tokens, phrase) {
    if (!phrase.length) return false;
    outer: for (let i = 0; i + phrase.length <= tokens.length; i++) {
      for (let j = 0; j < phrase.length; j++) if (!tokens[i + j].startsWith(phrase[j])) continue outer;
      return true;
    }
    return false;
  }
  const termMatches = (tokens, term) => term.split("+").every((p) => phraseMatches(tokens, normalize(p)));

  function classify(q, terms) {
    const tokens = normalize(q), hit = new Set();
    for (const t of terms) if (termMatches(tokens, t.term)) hit.add(t.level);
    const levels = [...hit].sort((a, b) => SEVERITY[b] - SEVERITY[a]);
    return { level: levels[0] || "GREEN", levels };
  }

  const MED = "(?:medicines?|medications?|drugs?|pills?|tablets?|injections?|herbs?|herbal\\s+\\w+|antibiotics?|painkillers?)";
  const MED_RX = [
    new RegExp(`\\b(?:what|which)\\s+(?:kind\\s+of\\s+|type\\s+of\\s+)?${MED}\\b`, "u"),
    new RegExp(`\\b${MED}\\s+(?:should|can|must|do)\\s+i\\s+(?:take|use|buy|get)\\b`, "u"),
    new RegExp(`\\b(?:give|recommend|prescribe|suggest|tell)\\s+(?:me\\s+)?(?:a\\s+|some\\s+|the\\s+)?${MED}\\b`, "u"),
    /\b(?:dose|doses|dosage|dosing|how\s+many\s+(?:pills|tablets|capsules)|how\s+much\s+(?:medicine|medication))\b/u,
    /\bprescri(?:be|ption)\b/u,
  ];
  const isMedication = (q) => { const t = normalize(q).join(" "); return MED_RX.some((r) => r.test(t)); };
  const isOutOfScope = (q, domain) => !normalize(q).some((w) => domain.some((p) => (p.length <= 3 ? w === p || w === p + "s" : w.startsWith(p))));

  function stem(w) {
    for (const p of ["pregnan", "menstru", "contracep", "breastfeed"]) if (w.startsWith(p)) return p;
    for (const s of ["ations", "ation", "ings", "ing", "edly", "ies", "ied", "ed", "ly", "es", "s"]) {
      if (w.length > s.length + 3 && w.endsWith(s)) return s === "ies" || s === "ied" ? w.slice(0, -s.length) + "y" : w.slice(0, -s.length);
    }
    return w;
  }
  const keywords = (text) => [...new Set(normalize(text).filter((w) => w.length > 1 && !STOP.has(w) && !/^\d+$/.test(w)).map(stem))];

  let PACK = null, INDEX = null;

  function buildIndex(pack) {
    const byId = new Map(pack.articles.map((a) => [a.id, a]));
    const entries = [], df = new Map();
    const add = (e) => { for (const w of new Set([...e.q, ...e.strong, ...e.weak])) df.set(w, (df.get(w) || 0) + 1); entries.push(e); };
    for (const c of pack.qa) {
      const a = byId.get(c.a); if (!a) continue;
      add({ item: { question: c.q, answer: c.ans, article: a }, q: new Set(keywords(c.q)), strong: new Set(keywords((c.t || "") + " " + a.title)), weak: new Set(keywords(c.ans)) });
    }
    for (const a of pack.articles) {
      const passages = [...a.paragraphs];
      if (a.keyPoints.length) passages.push(a.keyPoints.join(" "));
      if (a.whenToGetHelp.length) passages.push("See a health worker if: " + a.whenToGetHelp.join("; ") + ".");
      const strong = new Set(keywords(a.title + " " + a.summary));
      for (const p of passages) add({ item: { question: a.title, answer: p, article: a }, q: new Set(), strong, weak: new Set(keywords(p)) });
    }
    const n = Math.max(1, entries.length);
    let max = 0; for (const c of df.values()) max = Math.max(max, Math.log(1 + n / c));
    return { entries, df, n, max: max || 1 };
  }

  function search(question, minCoverage) {
    const q = keywords(question); if (!q.length) return [];
    const { entries, df, n, max } = INDEX;
    const idf = (w) => (df.has(w) ? Math.log(1 + n / df.get(w)) : max * 1.5);
    const total = q.reduce((s, w) => s + idf(w), 0);
    const out = [];
    for (const e of entries) {
      let found = 0, score = 0;
      for (const w of q) {
        const wt = idf(w);
        if (e.q.has(w)) { found += wt; score += wt * 2; }
        else if (e.strong.has(w)) { found += wt; score += wt * 1.6; }
        else if (e.weak.has(w)) { found += wt * 0.8; score += wt; }
      }
      const cov = total > 0 ? found / total : 0;
      if (cov >= minCoverage) out.push({ item: e.item, coverage: cov, score });
    }
    return out.sort((a, b) => b.score - a.score || b.coverage - a.coverage);
  }

  /** Same decision order as AskPipeline::decide on the server. */
  function decide(question) {
    const c = classify(question, PACK.terms);
    const special = c.levels.filter((l) => PATHWAY[l]);
    if (special.length) return { pathway: PATHWAY[special[0]], risk: c.level, alsoApplies: special.slice(1).map((l) => PATHWAY[l]) };
    if (isMedication(question)) return { pathway: "MEDICATION", risk: c.level };
    const matches = search(question, PACK.minConfidence || 0.5);
    if (!matches.length) return { pathway: isOutOfScope(question, PACK.domain) ? "OUT_OF_SCOPE" : "FALLBACK", risk: c.level };
    return { pathway: "ANSWER", risk: c.level, matches };
  }

  function ask(raw) {
    if (!PACK) return null;
    const q = String(raw).replace(/\s+/g, " ").trim().slice(0, 500);
    const d = decide(q);
    const out = { pathway: d.pathway, risk: d.risk, alsoApplies: d.alsoApplies || [], offline: true };
    if (d.pathway === "ANSWER") {
      const best = d.matches[0].item, a = best.article;
      Object.assign(out, {
        answer: best.answer, matchedQuestion: best.question,
        article: { slug: a.slug, title: a.title, version: a.version }, sources: a.sources, whenToGetHelp: a.whenToGetHelp,
        related: d.matches.slice(1, 3).map((m) => ({ question: m.item.question, slug: m.item.article.slug })),
        confidence: Math.round(d.matches[0].coverage * 1000) / 1000, generatedBy: "approved-passage",
      });
      if (d.risk === "AMBER") out.amberNote = PACK.amberNote;
    } else {
      out.message = PACK.messages[d.pathway] || PACK.messages.FALLBACK;
    }
    return out;
  }

  const store = { get(k) { try { return localStorage.getItem(k); } catch { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch {} } };

  /** Loads the library: network first (revalidated, ~80 KB), otherwise the copy saved by the service worker. */
  async function ensurePack(base, lang) {
    const url = base + "/api/offline-pack?lang=" + encodeURIComponent(lang || "en");
    let res = null;
    try { res = await fetch(url, { cache: "no-cache" }); } catch {}
    if ((!res || !res.ok) && "caches" in window) res = await caches.match(url);
    if (!res || !res.ok) return false;
    try {
      const pack = await res.clone().json();
      if (!PACK || PACK.hash !== pack.hash) { PACK = pack; INDEX = buildIndex(pack); }
      if ("caches" in window) caches.open("hh-offline").then((c) => c.put(url, res)).catch(() => {});
      store.set("hh_pack_info", JSON.stringify({ hash: pack.hash, articles: pack.articles.length, at: Date.now() }));
      return true;
    } catch { return false; }
  }

  const packInfo = () => { try { return JSON.parse(store.get("hh_pack_info") || "null"); } catch { return null; } };
  const articleSlugs = () => (PACK ? PACK.articles.map((a) => a.slug) : []);

  window.HHOffline = { ensurePack, ask, packInfo, articleSlugs, _decide: (q) => decide(q) };
})();
