// Run with Node.js: node tests/todo_sort.test.js
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync('public/assets/js/pages/todo.js', 'utf8');
const start = source.indexOf("  const todoSortList = page.querySelector('[data-todo-sort-list]');");
const end = source.indexOf("  const statusLayer =", start);
assert.ok(start >= 0 && end > start);
const rows = [
  ['D', 'external', false], ['A', 'cancelled', true], ['B', 'completed', true],
  ['A', 'pending', false], ['C', 'postponed', false], ['D', 'in_progress', false],
  ['A', 'pending', true], ['A', 'pending', false],
].map(([importance, status, routine], index) => ({
  id:index, dataset:{sortImportance:importance}, status:{dataset:{savedStatus:status,isRoutine:routine ? '1' : '0'}},
  querySelector() { return this.status; },
}));
const list = {rows:[...rows], querySelector(){return null;}, querySelectorAll(){return this.rows;}, append(row){this.rows.splice(this.rows.indexOf(row),1); this.rows.push(row);}};
const buttons = ['importance','type'].map(mode=>({dataset:{todoSort:mode}, attrs:{}, addEventListener(_name,fn){this.click=fn;}, setAttribute(key,value){this.attrs[key]=value;}}));
const context = {page:{querySelector(){return list;},querySelectorAll(){return buttons;}}};
vm.runInNewContext(source.slice(start,end),context);
buttons[0].click();
assert.deepEqual(list.rows.map(row=>row.id),[6,3,7,1,2,4,5,0]);
buttons[1].click();
assert.deepEqual(list.rows.map(row=>row.id),[6,2,1,3,7,5,4,0]);
assert.equal(buttons[1].attrs['aria-pressed'],'true');
rows[0].status.dataset.savedStatus='pending';
context.sortTodoRows();
assert.deepEqual(list.rows.map(row=>row.id),[6,2,1,3,7,0,5,4]);
console.log('PASS importance and routine ordering, stable ties, and status update');
