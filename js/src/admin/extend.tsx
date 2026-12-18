import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';
import RecentJobs from './components/RecentJobs';

/* Every setting. The defaults live in extend.php (Extend\Settings), not here. */
export default [
  new Extend.Admin()
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout-relay.enabled',
        type: 'boolean',
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.enabled'),
        help: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.enabled_help'),
      }),
      100
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout-relay.key',
        type: 'password',
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.key'),
        help: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.key_help'),
      }),
      90
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout-relay.per_minute',
        type: 'number',
        min: 1,
        max: 120,
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.per_minute'),
        help: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.per_minute_help'),
      }),
      80
    )
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout-relay.per_day',
        type: 'number',
        min: 1,
        max: 5000,
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.per_day'),
        help: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.per_day_help'),
      }),
      70
    )
    .customSetting(() => <RecentJobs />, 10),
];
