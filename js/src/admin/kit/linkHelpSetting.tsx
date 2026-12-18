import Link from 'flarum/common/components/Link';
import type AdminPage from 'flarum/admin/components/AdminPage';
import type Mithril from 'mithril';
import k from '../../common/kit/k';

export interface LinkHelpSettingOptions {
  setting: string;
  label: Mithril.Children;
  /** The help text before the link. */
  help: Mithril.Children;
  linkText: Mithril.Children;
  href: string;
  type?: 'text' | 'number' | 'url';
  placeholder?: string;
}

/**
 * A text setting whose help carries a link ("Get a key at …"). A setting's `help` is escaped text, so
 * a link there renders as raw HTML (rules.md UI 5); this is a customSetting that binds the same setting
 * key the page saves (core calls a customSetting with the page as `this`). Register it with
 * Extend.Admin().customSetting(linkHelpSetting(() => ({ … }))), passing the result itself, not an arrow
 * around it. The options are a function, like core's .setting(() => ({ … })): extend.ts runs when the admin
 * bundle loads, before the translator has its strings, and a trans() there breaks EVERY admin page.
 */
export default function linkHelpSetting(make: () => LinkHelpSettingOptions): (this: AdminPage) => Mithril.Children {
  return function (this: AdminPage) {
    const options = make();
    const id = k('setting', options.setting.replace(/[^a-z0-9]+/gi, '-'));
    const bound = this.setting(options.setting);

    return (
      <div className="Form-group">
        <label for={id}>{options.label}</label>
        <div className="helpText">
          {options.help}{' '}
          <Link href={options.href} external={true} target="_blank" rel="noopener noreferrer">
            {options.linkText}
          </Link>
        </div>
        <input id={id} className="FormControl" type={options.type || 'text'} placeholder={options.placeholder} bidi={bound} />
      </div>
    );
  };
}
