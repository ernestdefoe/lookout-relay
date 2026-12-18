import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import k, { cx, type KitAttrs } from './k';

export interface PinAttrs extends KitAttrs {
  /**
   * bottom: in the flow where it is, pinned to the bottom of the window while that spot is still
   * below the fold ("your rank", "Save"). top: pinned under the header once its spot has scrolled
   * above it (a filter bar).
   */
  edge?: 'top' | 'bottom';
}

/**
 * The replacement for position: sticky, which never sticks inside Flarum's page or most themes (they
 * clip overflow on an ancestor). A slot keeps the child's place in the flow; a scroll check (once per
 * frame) pins the child with position: fixed at the slot's left and width. The LESS sets where: under
 * the header (--kit-pin-offset) or above a bottom tab bar (FoF Mobile Tab).
 */
/**
 * How far down the screen the fixed bars at the top reach: walks down from the top edge, one fixed or
 * sticky element at a time (at most six), skipping the pinned bar itself.
 */
function topInset(own: HTMLElement): number {
  let y = 0;
  for (let i = 0; i < 6; i++) {
    const bar = document.elementsFromPoint(window.innerWidth / 2, y + 1).find((el) => {
      if (own.contains(el)) return false;
      const position = getComputedStyle(el).position;
      return position === 'fixed' || position === 'sticky';
    });
    if (!bar) break;
    const bottom = bar.getBoundingClientRect().bottom;
    if (bottom <= y + 1 || bottom > window.innerHeight / 2) break;
    y = bottom;
  }
  return y;
}

export default class Pin extends Component<PinAttrs> {
  private resize?: ResizeObserver;
  private pinned = false;
  private frame = 0;

  // One rect read per animation frame while scrolling. Not an IntersectionObserver: a fast scroll or a jump
  // link that carries the slot from below the window to above it crosses no threshold, so it never fires.
  private queue = () => {
    if (!this.frame) this.frame = requestAnimationFrame(this.update);
  };

  private update = () => {
    this.frame = 0;
    const slot = this.element as HTMLElement;
    const bar = slot.firstElementChild as HTMLElement | null;
    if (!bar) return;
    const box = slot.getBoundingClientRect();
    const height = bar.offsetHeight;
    slot.style.minHeight = height + 'px';

    let pin: boolean;
    let top = 0;
    if (this.attrs.edge === 'top') {
      // Pinned once the slot has gone under whatever is fixed at the top of the screen, so the bar never
      // hides beneath it: the header, and any bar a theme or extension fixes under it (a score ticker,
      // an announcement). The CSS offset is the floor.
      top = Math.max(parseFloat(getComputedStyle(bar).scrollMarginTop) || 0, topInset(bar) + 8);
      pin = box.top < top;
    } else {
      // Pinned while the slot is still below the fold.
      pin = box.top + height > window.innerHeight;
    }

    if (pin !== this.pinned) {
      this.pinned = pin;
      bar.classList.toggle('is-pinned', pin);
      if (!pin) bar.style.left = bar.style.width = '';
    }
    if (pin) {
      bar.style.left = box.left + 'px';
      bar.style.width = box.width + 'px';
      if (top) bar.style.top = top + 'px';
    } else {
      bar.style.top = '';
    }
  };

  view(vnode: Mithril.Vnode<PinAttrs, this>) {
    const edge = this.attrs.edge || 'bottom';

    return (
      <div className={cx(k('Pin'), k('Pin', edge), this.attrs.className)}>
        <div className={k('Pin', 'bar')}>{vnode.children}</div>
      </div>
    );
  }

  oncreate(vnode: Mithril.VnodeDOM<PinAttrs, this>) {
    super.oncreate(vnode);
    window.addEventListener('scroll', this.queue, { passive: true });
    window.addEventListener('resize', this.queue);
    this.resize = new ResizeObserver(this.queue);
    this.resize.observe(this.element as HTMLElement);
    this.update();
  }

  onremove(vnode: Mithril.VnodeDOM<PinAttrs, this>) {
    super.onremove(vnode);
    window.removeEventListener('scroll', this.queue);
    window.removeEventListener('resize', this.queue);
    this.resize?.disconnect();
    cancelAnimationFrame(this.frame);
  }
}
