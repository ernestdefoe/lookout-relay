import Component from 'flarum/common/Component';
import Icon from 'flarum/common/components/Icon';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface Tab {
  key: string;
  label: Mithril.Children;
  icon?: string;
  /** A small count after the label. */
  count?: number | string;
}

export interface TabsAttrs extends KitAttrs {
  tabs: Tab[];
  active: string;
  onchange: (key: string) => void;
  /** Read aloud for the tab list. */
  label: string;
}

/**
 * Switches between views of one page (role="tablist"). Arrow keys, Home and End move between tabs;
 * every other key is left alone. On a phone the row scrolls sideways instead of wrapping.
 */
export default class Tabs extends Component<TabsAttrs> {
  view() {
    const { tabs, active, label, className } = this.attrs;

    return (
      <div className={cx(k('Tabs'), className)} role="tablist" aria-label={label} onkeydown={this.keydown.bind(this)}>
        {tabs.map((tab) => {
          const on = tab.key === active;

          return (
            <button
              key={tab.key}
              type="button"
              role="tab"
              className={cx(k('Tabs', 'tab'), on && 'is-active')}
              aria-selected={on ? 'true' : 'false'}
              tabindex={on ? 0 : -1}
              data-tab={tab.key}
              onclick={() => this.attrs.onchange(tab.key)}
            >
              {tab.icon ? <Icon name={tab.icon} className={k('Tabs', 'icon')} /> : null}
              <span className={k('Tabs', 'label')}>{tab.label}</span>
              {tab.count !== undefined ? <span className={k('Tabs', 'count')}>{tab.count}</span> : null}
            </button>
          );
        })}
      </div>
    );
  }

  // A block with an if, never `e.key === 'X' && …`: Mithril reads a handler that returns false as
  // preventDefault, which would swallow every other key (rules.md UI 8).
  keydown(e: KeyboardEvent): void {
    const keys = this.attrs.tabs.map((tab) => tab.key);
    const at = keys.indexOf(this.attrs.active);
    let next = -1;

    if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = (at + 1) % keys.length;
    if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = (at - 1 + keys.length) % keys.length;
    if (e.key === 'Home') next = 0;
    if (e.key === 'End') next = keys.length - 1;

    if (next < 0) return;

    e.preventDefault();
    this.attrs.onchange(keys[next]);
    requestAnimationFrame(() => {
      const button = (this.element as HTMLElement).querySelector<HTMLElement>('[data-tab="' + keys[next] + '"]');
      button?.focus();
      button?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    });
  }
}
