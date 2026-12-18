import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface GridAttrs extends KitAttrs {
  /** The narrowest a column may get before the grid drops one, e.g. '260px'. Default 220px. */
  min?: string;
}

/** Columns that fill the width and fold to one on a phone, never running off the edge (min(…, 100%)). */
export default class Grid extends Component<GridAttrs> {
  view(vnode: Mithril.Vnode<GridAttrs, this>) {
    const { min, className, style, ...rest } = this.attrs as GridAttrs & { style?: Record<string, string> };

    return (
      <div className={cx(k('Grid'), className)} style={min ? { ...style, '--kit-min': min } : style} {...rest}>
        {vnode.children}
      </div>
    );
  }
}
