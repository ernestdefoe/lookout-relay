import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface StatAttrs extends KitAttrs {
  value: Mithril.Children;
  label: Mithril.Children;
  icon?: string;
  /** A Pill beside the value, e.g. <Pill tone="success">+12%</Pill>. */
  delta?: Mithril.Children;
}

/** One number with its label. Numbers are tabular and never wrap. */
export default class Stat extends Component<StatAttrs> {
  view() {
    const { value, label, icon, delta, className, ...rest } = this.attrs;

    return (
      <div className={cx(k('Stat'), className)} {...rest}>
        <div className={k('Stat', 'label')}>
          {icon ? <Icon name={icon} className={k('Stat', 'icon')} /> : null}
          {label}
        </div>
        <div className={k('Stat', 'line')}>
          <span className={k('Stat', 'value')}>{value}</span>
          {delta}
        </div>
      </div>
    );
  }
}

/** A row of Stats: columns on wide screens, a row that scrolls sideways on a phone (it never stacks). */
export class StatRow extends Component<KitAttrs> {
  view(vnode: Mithril.Vnode<KitAttrs, this>) {
    const { className, ...rest } = this.attrs;

    return (
      <div className={cx(k('StatRow'), className)} {...rest}>
        {vnode.children}
      </div>
    );
  }
}
