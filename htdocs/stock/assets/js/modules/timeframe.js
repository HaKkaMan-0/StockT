/* 刻度切換：1／5／15／60 分、4H、日、週，控制 K 線第一格（目前股票那格）。 */
Modules.register('timeframe', {
  title: '刻度切換',
  header: false,
  mount(body) {
    const seg = U.el('div', { class: 'seg tf-seg' });
    KChart.TIMEFRAMES.forEach((tf) => {
      seg.append(U.el('button', { type: 'button', dataset: { tf }, onclick: () => Store.set('tf', tf) }, KChart.TF_LABEL[tf]));
    });
    body.append(U.el('div', { class: 'tf-mod' }, seg));
    const render = (tf) => seg.querySelectorAll('button').forEach((b) => b.classList.toggle('active', b.dataset.tf === tf));
    const off = Store.on('tf', render);
    render(Store.get('tf'));
    return { destroy: off };
  },
});
