'use strict';
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { JSDOM } = require('jsdom');
const script = readFileSync('assets/js/bia-ui-localization.js', 'utf8');
const tick = () => new Promise(resolve => setTimeout(resolve, 15));

function fixture(lang = 'th') {
  const html = '<!doctype html><html lang="' + lang + '"><body><div id="badges" class="bia-course-top-badges"><span>Free</span></div><div id="content">Free</div></body></html>';
  const dom = new JSDOM(html, { runScripts: 'outside-only', url: 'https://example.test/' });
  dom.window.BIALearnUIStrings = {
    th: { Free: 'ฟรี', Locked: 'ล็อกอยู่', Success: 'สำเร็จ', 'HTTP 403': 'ไม่สามารถดำเนินการได้ เนื่องจากคำขอถูกปฏิเสธ (403)' },
    en: { 'ฟรี': 'Free', 'ล็อกอยู่': 'Locked', 'สำเร็จ': 'Success', 'ไม่สามารถดำเนินการได้ เนื่องจากคำขอถูกปฏิเสธ (403)': 'Request forbidden (403)' }
  };
  dom.window.eval(script);
  dom.window.document.dispatchEvent(new dom.window.Event('DOMContentLoaded'));
  return dom;
}
test('badge changes with selected language without touching course content', async () => {
  const d = fixture('th-TH');
  try {
    await tick();
    assert.equal(d.window.document.querySelector('#badges span').textContent, 'ฟรี');
    assert.equal(d.window.document.querySelector('#content').textContent, 'Free');
    d.window.document.documentElement.lang = 'en-US';
    await tick();
    assert.equal(d.window.document.querySelector('#badges span').textContent, 'Free');
  } finally { d.window.close(); }
});
test('new Tutor toast is translated and updates after locale switch', async () => {
  const d = fixture('en');
  try {
    const toast = d.window.document.createElement('div');
    toast.className = 'tutor-toast';
    toast.textContent = 'สำเร็จ';
    d.window.document.body.appendChild(toast);
    await tick();
    assert.equal(toast.textContent, 'Success');
    d.window.document.documentElement.lang = 'th';
    await tick();
    assert.equal(toast.textContent, 'สำเร็จ');
    toast.textContent = 'HTTP 403';
    await tick();
    assert.match(toast.textContent, /403/);
    assert.notEqual(toast.textContent, 'HTTP 403');
  } finally { d.window.close(); }
});
test('unrecognized toast and learner content are left unchanged', async () => {
  const d = fixture('th');
  try {
    const toast = d.window.document.createElement('div');
    toast.className = 'tutor-toast';
    toast.textContent = 'Custom response from user';
    d.window.document.body.appendChild(toast);
    await tick();
    assert.equal(toast.textContent, 'Custom response from user');
  } finally { d.window.close(); }
});

test('Tutor React toast title and description follow the selected locale', async () => {
  const d = fixture('th-TH');
  try {
    const toast = d.window.document.createElement('div');
    toast.setAttribute('data-cy', 'tutor-toast');
    toast.innerHTML = '<h5>Success</h5><p>HTTP 403</p>';
    d.window.document.body.appendChild(toast);
    await tick();
    assert.equal(toast.querySelector('h5').textContent, 'สำเร็จ');
    assert.equal(toast.querySelector('p').textContent,
      'ไม่สามารถดำเนินการได้ เนื่องจากคำขอถูกปฏิเสธ (403)');
    d.window.document.documentElement.lang = 'en-US';
    await tick();
    assert.equal(toast.querySelector('h5').textContent, 'Success');
    assert.equal(toast.querySelector('p').textContent, 'Request forbidden (403)');
  } finally { d.window.close(); }
});
