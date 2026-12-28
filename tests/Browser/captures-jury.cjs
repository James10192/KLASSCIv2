const puppeteer = require('puppeteer-core');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
 const browser = await puppeteer.launch({executablePath:process.env.CHROME_PATH, args:['--no-sandbox']});
 try {
  const page = await browser.newPage();
  await page.setViewport({width:1440,height:900});
  const report = {revision:process.env.SHA, screens:[]};
  for (const name of ['depart','formation','bilan','jury']) {
   await page.goto('http://127.0.0.1:8419/'+name+'.html',{waitUntil:'networkidle2', timeout:60000});
   await page.evaluate(()=>document.fonts.ready);
   const text = await page.evaluate(()=>document.body.innerText);
   assert(text.length>45 && !text.includes('Exception'));
   assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   if(name==='jury') assert.equal(text.includes('Harmonisation'), process.env.VERSION==='apres');
   if(name==='bilan') assert(text.includes('Bâtiment 1A'));
   await page.screenshot({path:'preuves/'+name+'.png',...(name==='jury'?{clip:await page.$eval('.juy-hero',e=>e.getBoundingClientRect().toJSON())}:{})});
   report.screens.push({name,visible:text.length});
  }
  fs.writeFileSync('preuves/rapport.json', JSON.stringify(report));
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
