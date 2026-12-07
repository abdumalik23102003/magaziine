<style>
    .pos { --pos-card: rgba(255, 255, 255, .03); --pos-line: rgba(255, 255, 255, .09); --pos-green: #34d399; --pos-red: #fb7185; --pos-blue: #6366f1; --pos-amber: #fbbf24; }
    html:not(.dark) .pos { --pos-card: rgba(0, 0, 0, .025); --pos-line: rgba(0, 0, 0, .1); }
    .pos-muted { opacity: .62; font-size: .85rem; }
    .pos-red { color: var(--pos-red); }
    .pos-green { color: var(--pos-green); }
    .pos-h2 { margin: 0; font-size: 1.25rem; font-weight: 800; }

    .pos-stats { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: .75rem; margin-bottom: 1rem; }
    .pos-stat { display: flex; align-items: center; gap: .85rem; padding: 1rem; border-radius: 1rem; border: 1px solid color-mix(in srgb, var(--tone, #888) 55%, transparent); background: color-mix(in srgb, var(--tone, #888) 7%, transparent); min-width: 0; }
    .pos-stat .ico { display: grid; place-items: center; flex: none; width: 2.9rem; height: 2.9rem; border-radius: .85rem; background: color-mix(in srgb, var(--tone, #888) 18%, transparent); color: var(--tone); }
    .pos-stat small { display: block; font-size: .68rem; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }
    .pos-stat b { display: block; font-size: 1.45rem; line-height: 1.25; font-weight: 800; }
    .pos-stat-status { flex-direction: column; align-items: stretch; justify-content: center; gap: .6rem; border-color: var(--pos-line); background: var(--pos-card); }
    .pos-status-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }

    .pos-chip { padding: .2rem .65rem; border-radius: 999px; font-size: .8rem; font-weight: 700; }
    .pos-chip-green { background: rgba(52, 211, 153, .15); color: var(--pos-green); }
    .pos-chip-amber { background: rgba(251, 191, 36, .15); color: var(--pos-amber); }

    .pos-layout { display: grid; grid-template-columns: minmax(0, 1fr) 22rem; gap: 1rem; align-items: start; }
    .pos-main { display: flex; flex-direction: column; gap: 1rem; min-width: 0; }
    .pos-panel { padding: 1.25rem; border-radius: 1.1rem; border: 1px solid var(--pos-line); background: var(--pos-card); }
    .pos-panel-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
    .pos-panel-head p { margin: .35rem 0 0; }
    .pos-live { display: inline-block; width: .55rem; height: .55rem; margin-left: .35rem; border-radius: 50%; background: var(--pos-green); box-shadow: 0 0 .6rem var(--pos-green); }

    .pos-tabs { display: flex; flex-wrap: wrap; gap: .5rem; padding-top: .9rem; margin-bottom: .9rem; border-top: 1px solid var(--pos-line); }
    .pos-tab { display: inline-flex; align-items: center; gap: .5rem; padding: .55rem 1rem; border-radius: .8rem; border: 0; background: var(--pos-card); font-weight: 700; cursor: pointer; color: inherit; }
    .pos-tab i { width: .55rem; height: .55rem; border-radius: 50%; background: currentColor; opacity: .45; }
    .pos-tab em { padding: .05rem .45rem; border-radius: .5rem; background: rgba(128, 128, 128, .2); font-style: normal; font-size: .75rem; }
    .pos-tab.on { background: var(--pos-green); color: #04231a; }
    .pos-tab.on i { opacity: 1; }
    .pos-tab.on em { background: rgba(0, 0, 0, .18); }

    .pos-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; padding: .55rem 1rem; border-radius: .75rem; border: 0; font-weight: 700; font-size: .85rem; cursor: pointer; text-decoration: none; color: #fff; }
    .pos-btn-green { background: #2f9e6e; }
    .pos-btn-blue { background: #3b5bdb; }
    .pos-btn-ghost { background: rgba(128, 128, 128, .18); color: inherit; }
    .pos-btn-wide { width: 100%; padding: .7rem 1rem; }
    .pos-btn:hover { filter: brightness(1.1); }

    .pos-search { min-width: 15rem; padding: .5rem .85rem; border-radius: .75rem; border: 1px solid var(--pos-line); background: transparent; color: inherit; }

    .pos-courier { display: flex; flex-wrap: wrap; align-items: center; gap: .65rem .85rem; padding: .75rem 0; border-top: 1px solid var(--pos-line); }
    .pos-courier:first-of-type { border-top: 0; }
    .pos-avatar { display: grid; place-items: center; flex: none; width: 2.5rem; height: 2.5rem; border-radius: 50%; background: rgba(99, 102, 241, .2); font-weight: 800; }
    .pos-courier-info { flex: 1 1 11rem; min-width: 11rem; display: flex; flex-direction: column; overflow-wrap: anywhere; }
    .pos-courier-actions { flex: 1 1 16rem; }
    .pos-courier-debt { flex: none; min-width: 6.5rem; text-align: right; white-space: nowrap; }
    .pos-courier-debt small { display: block; font-size: .65rem; letter-spacing: .08em; text-transform: uppercase; opacity: .7; }

    .pos-filters { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-bottom: .9rem; }
    .pos-filters .pos-search { min-width: 9rem; }
    .pos-orders { display: grid; grid-template-columns: repeat(auto-fill, minmax(19rem, 1fr)); gap: .75rem; }
    .pos-order { display: flex; flex-direction: column; gap: .45rem; padding: .9rem; border-radius: 1rem; border: 1px solid var(--pos-line); background: var(--pos-card); }
    .pos-order.is-fresh { border-color: var(--pos-red); box-shadow: 0 0 0 1px var(--pos-red); }
    .pos-tone-warning { border-left: 4px solid var(--pos-amber); }
    .pos-tone-success { border-left: 4px solid var(--pos-green); }
    .pos-tone-danger { border-left: 4px solid var(--pos-red); }
    .pos-tone-info, .pos-tone-primary { border-left: 4px solid var(--pos-blue); }
    .pos-order-head, .pos-order-line, .pos-order-sum { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    .pos-order-no { font-weight: 800; }
    .pos-order-badges { display: inline-flex; gap: .3rem; }
    .pos-order-ids { display: flex; flex-wrap: wrap; gap: .3rem; }
    .pos-id { padding: .1rem .45rem; border-radius: .4rem; background: rgba(128, 128, 128, .18); font-size: .72rem; font-family: ui-monospace, monospace; }
    .pos-order-actions { display: flex; flex-wrap: wrap; gap: .4rem; margin-top: .25rem; }

    .pos-feed { position: sticky; top: 5rem; }
    .pos-feed-row { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: .55rem 0; border-top: 1px solid var(--pos-line); font-size: .85rem; text-decoration: none; color: inherit; }
    .pos-empty { padding: 1.5rem; text-align: center; opacity: .6; }

    @media (max-width: 1280px) { .pos-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 1024px) { .pos-layout { grid-template-columns: minmax(0, 1fr); } .pos-feed { position: static; } }
    @media (max-width: 640px) { .pos-stats { grid-template-columns: minmax(0, 1fr); } .pos-search { min-width: 0; width: 100%; } .pos-courier { flex-wrap: wrap; } }
</style>
