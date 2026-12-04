import app from 'flarum/admin/app';

app.initializers.add('nwnuyhs-for-you', () => {
  app.registry.for('nwnuyhs-for-you').registerSetting({
    setting: 'nwnuyhs-for-you.default',
    type: 'boolean',
    label: app.translator.trans('nwnuyhs-for-you.admin.settings.default_label'),
    help: app.translator.trans('nwnuyhs-for-you.admin.settings.default_help'),
  });
});
