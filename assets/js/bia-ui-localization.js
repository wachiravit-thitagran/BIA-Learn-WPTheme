/* global BIALearnUIStrings */
(function () {
  'use strict';
  if (typeof document === 'undefined' || typeof MutationObserver === 'undefined') return;
  var strings = window.BIALearnUIStrings;
  if (!strings || !strings.th || !strings.en) return;

  // Only translate status badges and notifications, never user-generated course content.
  var selector = [
    '.bia-course-top-badges > span', '.badge-muted', '.tutor-badge',
    '[class*="tutor-badge-"]', '.tutor-toast', '[class*="tutor-toast-"]',
    '.tutor-notification', '[data-cy="tutor-toast"]', '.Toastify__toast', '.toastify',
    '.tutor-alert[role="alert"]'
  ].join(',');
  function locale() {
    var lang = String(document.documentElement.getAttribute('lang') || '').toLowerCase();
    if (/^th(?:[-_]|$)/.test(lang)) return 'th';
    if (/^en(?:[-_]|$)/.test(lang)) return 'en';
    return null;
  }
  function localizedText(value, lang) {
    var original = String(value || '');
    var trimmed = original.trim();
    if (!trimmed || !lang) return original;
    var translated = strings[lang][trimmed];
    return typeof translated === 'string' ? original.replace(trimmed, translated) : original;
  }
  function translateElement(element) {
    var lang = locale();
    if (!lang) return;
    var walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    var node;
    while ((node = walker.nextNode())) {
      var result = localizedText(node.nodeValue, lang);
      if (result !== node.nodeValue) node.nodeValue = result;
    }
    ['aria-label', 'title'].forEach(function (attr) {
      if (!element.hasAttribute(attr)) return;
      var value = element.getAttribute(attr);
      var result = localizedText(value, lang);
      if (result !== value) element.setAttribute(attr, result);
    });
  }
  function scan(root) {
    if (!root || (root.nodeType !== 1 && root.nodeType !== 9)) return;
    if (root.nodeType === 1 && root.matches(selector)) translateElement(root);
    root.querySelectorAll(selector).forEach(translateElement);
  }
  function start() {
    scan(document);
    new MutationObserver(function (records) {
      records.forEach(function (record) {
        if (record.type === 'attributes' && record.attributeName === 'lang') {
          scan(document);
          return;
        }
        if (record.type !== 'childList') return;
        if (record.target.nodeType === 1 && record.target.closest(selector)) {
          translateElement(record.target.closest(selector));
        }
        record.addedNodes.forEach(function (node) {
          if (node.nodeType === 1) scan(node);
        });
      });
    }).observe(document.documentElement, {
      subtree: true, childList: true, attributes: true, attributeFilter: ['lang']
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
