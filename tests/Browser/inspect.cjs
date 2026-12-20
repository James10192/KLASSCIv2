// Lecture seule. Aucune donnée du dossier ou valeur de formulaire ne sort du navigateur.
module.exports = function inspect() {
  const width = document.documentElement.clientWidth;
  const targets = [...document.querySelectorAll('button, a[href], input, select, textarea, summary, [role="button"]')];
  const issues = [];
  for (const [index, el] of targets.entries()) {
    const r = el.getBoundingClientRect();
    const style = getComputedStyle(el);
    if (!r.width || !r.height || r.bottom <= 0 || r.top >= innerHeight ||
        style.visibility !== 'visible' || style.opacity === '0' || el.closest('[hidden],[inert]')) continue;
    const reasons = [];
    if (r.width < 44 || r.height < 44) reasons.push('taille');
    if (r.left < -1 || r.right > width+1) reasons.push('débordement');
    const x = r.left+r.width/2, y = r.top+r.height/2;
    if (x>=0 && x<width && y>=0 && y<innerHeight && !el.contains(document.elementFromPoint(x,y))) reasons.push('centre masqué');
    if (reasons.length) issues.push({index,tag:el.tagName,w:Math.round(r.width),h:Math.round(r.height),reasons});
  }
  return {width,overflow:Math.max(0,Math.max(document.documentElement.scrollWidth,document.body.scrollWidth)-width),issues};
};
