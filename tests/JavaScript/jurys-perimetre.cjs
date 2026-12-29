const assert=require('node:assert/strict')
global.window=global
global.Option=class {constructor(text,value){this.text=text;this.value=String(value)}}
require(process.cwd()+'/public/js/jurys-index.js')
function form(){
  const elements={namedItem(n){return this[n]}}
  for (const name of ['departement_id','classe_id','parcours_id','semestre']){
    elements[name]={value:'',options:[new Option('', ''),new Option('A',1),new Option('B',2)],replaceChildren(...options){this.options=options}, get selectedIndex(){return this.options.findIndex(o=>o.value===this.value)}, dispatchEvent(){}}
  }
  return {elements,querySelector(){return {}}}
}
const f=form(),m=form()
global.location={href:'https://example.test/?departement_id=10&classe_id=109&nouveau=1'}
global.history={replaceState(){}}
const vm=juryIndex([109,110,111,113,114,115].map(id=>({id,name:'L'+id,parcours:id<113?1:2,departement:10})))
vm.$nextTick=cb=>cb(); vm.$refs={filtres:f,creation:m,dialogue:{showModal(){}}}
for(const x of [f,m])x.elements.departement_id.options=[new Option('',''),new Option('GT',10),new Option('CI',20)]
f.elements.departement_id.value='10';f.elements.classe_id.value='109';vm.init()
assert.equal(m.elements.classe_id.value,'109');assert.equal(m.elements.classe_id.options.length,7)
assert.equal(vm.classeRequise,false)
m.elements.parcours_id.value='2';vm.cascade(m);assert.equal(m.elements.classe_id.value,'');assert.equal(m.elements.classe_id.options.length,4);assert.equal(vm.classeRequise,true)
m.elements.departement_id.value='20';vm.cascade(m);assert.equal(m.elements.classe_id.options.length,1);assert.equal(m.elements.parcours_id.value,'');assert.equal(vm.classeRequise,true)
m.elements.departement_id.value='';vm.cascade(m);assert.equal(m.elements.classe_id.options.length,7);assert.equal(vm.classeRequise,false)
console.log('cascade + préremplissage OK')
