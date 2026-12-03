<style>
    .pos { --pos-menu-bg: #1b1d27; }
    html:not(.dark) .pos { --pos-menu-bg: #ffffff; }

    .pos-topbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
    .pos-topbar .pos-tabs { padding: 0; margin: 0; border: 0; }
    .pos-topbar .pos-tab { min-height: 2.75rem; font-size: 1rem; }

    .pos-queue { display: flex; flex-direction: column; gap: 1rem; }
    .pos-q-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: .5rem 1rem; margin-bottom: .75rem; }
    .pos-count { display: inline-block; min-width: 1.6rem; padding: .05rem .5rem; margin-left: .35rem; border-radius: .6rem; background: rgba(128, 128, 128, .2); font-size: .85rem; text-align: center; }
    .pos-q-new .pos-count, .pos-q-courier .pos-count, .pos-q-cash .pos-count { background: var(--pos-amber); color: #2b1d00; }
    .pos-q.is-empty { padding-top: .8rem; padding-bottom: .8rem; opacity: .75; }
    .pos-q.is-empty .pos-q-head { margin-bottom: .15rem; }
    .pos-q.is-empty p { margin: 0; }
    .pos-allclear { font-size: 1.1rem; }

    .pos-order-items { font-size: .9rem; }

    .pos-order-actions { align-items: stretch; flex-wrap: nowrap; }
    .pos-order-actions .pos-btn { min-height: 2.9rem; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; }
    .pos-order-main { flex: 1 1 auto; font-size: 1rem; }
    .pos-menu { position: relative; flex: none; }
    .pos-menu-btn { width: 2.9rem; padding: 0; font-size: 1.3rem; line-height: 1; }
    .pos-menu-list { position: absolute; right: 0; top: calc(100% + .3rem); z-index: 40; min-width: 15rem; padding: .35rem; border-radius: .8rem; border: 1px solid var(--pos-line); background: var(--pos-menu-bg); box-shadow: 0 .75rem 2rem rgba(0, 0, 0, .35); }
    .pos-menu-item { display: flex; align-items: center; width: 100%; min-height: 2.75rem; padding: .5rem .75rem; border: 0; border-radius: .6rem; background: transparent; color: inherit; font: inherit; text-align: left; text-decoration: none; cursor: pointer; }
    .pos-menu-item:hover { background: var(--pos-card); }
    .pos-menu-item.is-danger { color: var(--pos-red); }
</style>
