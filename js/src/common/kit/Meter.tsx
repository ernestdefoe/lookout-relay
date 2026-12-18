import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface MeterAttrs extends KitAttrs {
  value: number;
  max?: number;
  /** Read aloud and shown above the bar. */
  label: Mithril.Children;
  /** Shown at the right of the label, e.g. "320 / 500 XP". Default: the percentage. */
  valueText?: string;
}

/** A labelled progress bar (role="progressbar"). The track is --control-bg, so it shows in dark mode too. */
export default class Meter extends Component<MeterAttrs> {
  view() {
    const { value, max = 100, label, valueText, className, ...rest } = this.attrs;
    const share = max > 0 ? Math.min(1, Math.max(0, value / max)) : 0;
    const text = valueText || Math.round(share * 100) + '%';

    return (
      <div className={cx(k('Meter'), className)} {...rest}>
        <div className={k('Meter', 'head')}>
          <span className={k('Meter', 'label')}>{label}</span>
          <span className={k('Meter', 'value')}>{text}</span>
        </div>
        <div className={k('Meter', 'track')} role="progressbar" aria-valuemin={0} aria-valuemax={max} aria-valuenow={value} aria-valuetext={text}>
          <div className={k('Meter', 'fill')} style={{ width: share * 100 + '%' }} />
        </div>
      </div>
    );
  }
}
