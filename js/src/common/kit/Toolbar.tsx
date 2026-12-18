import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface ToolbarAttrs extends KitAttrs {
  /**
   * Controls that open something (a Dropdown, a sort menu, a primary Button). They sit OUTSIDE the
   * scrolling part, because a box that scrolls sideways also clips anything that drops out of it.
   */
  end?: Mithril.Children;
}

/**
 * A bar of filters above a list. Its children (Pills, Tabs, small Buttons) wrap on wide screens and
 * scroll sideways on a phone instead of stacking into a tall block; `end` stays put at the right.
 */
export default class Toolbar extends Component<ToolbarAttrs> {
  view(vnode: Mithril.Vnode<ToolbarAttrs, this>) {
    const { end, className, ...rest } = this.attrs;

    return (
      <div className={cx(k('Toolbar'), className)} {...rest}>
        <div className={k('Toolbar', 'scroll')}>{vnode.children}</div>
        {end ? <div className={k('Toolbar', 'end')}>{end}</div> : null}
      </div>
    );
  }
}
