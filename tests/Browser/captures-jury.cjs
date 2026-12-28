const puppeteer = require('puppeteer-core');
const fs = require('node:fs');
const assert = require('node:assert/strict');
(async () => {
 const browser = await puppeteer.launch({executablePath:process.env.CHROME_PATH, args:['--no-sandbox']});
 try {
  const page = await browser.newPage();
  const report = {revision:process.env.SHA, screens:[]};
  for (const width of [1440,390]) {
   await page.setViewport({width,height:width===390?844:900,deviceScaleFactor:width===390?2:1});
   await page.goto('http://127.0.0.1:8419/personnel.html',{waitUntil:'networkidle2', timeout:60000});
   await page.evaluate(()=>document.fonts.ready);
   await page.click('input[name=staff][value=Comptable]');
   const guide = await page.$eval('.ast-guide', el=>el.textContent);
   console.log(width,guide);
   assert.equal(guide.includes('Camille Exemple · Comptable'), process.env.VERSION==='apres');
   await page.evaluate(()=>window.scrollTo(0,0));
   await page.screenshot({path:'preuves/personnel'+width+'.png',fullPage:width===390});
   report.screens.push({width,guide});
  }
  fs.writeFileSync('preuves/rapport.json', JSON.stringify(report));
 } finally {await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
