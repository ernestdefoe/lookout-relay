import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import Link from 'flarum/common/components/Link';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface CardAttrs extends KitAttrs {
  title?: Mithril.Children;
  /** Makes the title a link. */
  href?: string;
  icon?: string;
  /** One muted line under the title (author, date, counts). */
  meta?: Mithril.Children;
  /** Buttons or a Dropdown at the top right. Never clipped: the card does not hide overflow. */
  actions?: Mithril.Children;
  /** A picture or embed above the title, in its own clipped box. */
  media?: Mithril.Children;
  footer?: Mithril.Children;
}

/**
 * A surface for one thing: title, meta line, body, footer. Colours come from the forum's properties, so
 * themes and dark mode carry over; the card itself never clips (an open Dropdown inside stays visible).
 */
export default class Card extends Component<CardAttrs> {
  view(vnode: Mithril.Vnode<CardAttrs, this>) {
    const { title, href, icon, meta, actions, media, footer, className, ...rest } = this.attrs;
    const heading = title ? (
      <h3 className={k('Card', 'title')}>
        {icon ? <Icon name={icon} className={k('Card', 'icon')} /> : null}
        {href ? <Link href={href}>{title}</Link> : title}
      </h3>
    ) : null;

    return (
      <div className={cx(k('Card'), className)} {...rest}>
        {media ? <div className={k('Card', 'media')}>{media}</div> : null}
        {heading || actions ? (
          <div className={k('Card', 'head')}>
            <div className={k('Card', 'heading')}>
              {heading}
              {meta ? <div className={k('Card', 'meta')}>{meta}</div> : null}
            </div>
            {actions ? <div className={k('Card', 'actions')}>{actions}</div> : null}
          </div>
        ) : null}
        {vnode.children && (vnode.children as any[]).length !== 0 ? <div className={k('Card', 'body')}>{vnode.children}</div> : null}
        {footer ? <div className={k('Card', 'footer')}>{footer}</div> : null}
      </div>
    );
  }
}
