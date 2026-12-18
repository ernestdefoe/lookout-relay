import app from 'flarum/admin/app';
import Extend from 'flarum/common/extenders';

/* Every setting and permission. The defaults live in extend.php (Extend\Settings), not here. */
export default [
  new Extend.Admin()
    .setting(
      () => ({
        setting: 'ernestdefoe-lookout-relay.title_max_length',
        type: 'number',
        min: 1,
        max: 200,
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.title_max_length'),
        help: app.translator.trans('ernestdefoe-lookout-relay.admin.settings.title_max_length_help'),
      }),
      100
    )
    .permission(
      () => ({
        permission: 'ernestdefoe-lookout-relay.create',
        icon: 'fas fa-cube',
        label: app.translator.trans('ernestdefoe-lookout-relay.admin.permissions.create'),
      }),
      'start',
      50
    ),
];
