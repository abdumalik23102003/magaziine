// Yagona pul formati: 1250000 -> "1 250 000 so'm". Qo'shimcha layoutdagi window.FM_CURRENCY dan olinadi.
(function () {
  window.FM_money = function (n) {
    var v = Math.round(Number(n) || 0);
    var s = String(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    var c = window.FM_CURRENCY || {};
    return (v < 0 ? '-' : '') + s + ' ' + (c.suffix || "so'm");
  };
})();
