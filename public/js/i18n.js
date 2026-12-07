/* Brauzerdagi matnlar: layout window.FM_I18N = {locale, t} ni beradi (lang/{uz,ru,en}/js.php).
   FM_t('kalit', {name: 'x'}) -> ':name' o'rniga qiymat qo'yadi; FM_tc('kalit', n) "bir|ko'p" shakllardan birini tanlaydi. */
(function () {
  'use strict';

  const data = window.FM_I18N || { locale: 'uz', t: {} };

  function fill(text, vars) {
    let out = String(text);
    Object.keys(vars || {}).forEach((name) => { out = out.split(':' + name).join(String(vars[name])); });
    return out;
  }

  /* Laravel MessageSelector bilan bir xil qoida: uz = bitta shakl, ru = 3 shakl, en = 2 shakl. */
  function pluralIndex(n) {
    const count = Math.abs(Number(n) || 0);
    if (data.locale === 'ru') {
      if (count % 10 === 1 && count % 100 !== 11) return 0;
      if (count % 10 >= 2 && count % 10 <= 4 && (count % 100 < 10 || count % 100 >= 20)) return 1;
      return 2;
    }
    if (data.locale === 'en') return count === 1 ? 0 : 1;
    return 0;
  }

  window.FM_t = function (key, vars) {
    const text = data.t[key];
    return text === undefined ? key : fill(text, vars);
  };

  window.FM_tc = function (key, count, vars) {
    const text = data.t[key];
    if (text === undefined) return key;
    const forms = String(text).split('|');
    const form = forms[Math.min(pluralIndex(count), forms.length - 1)];
    return fill(form, Object.assign({ count: count }, vars || {}));
  };
})();
