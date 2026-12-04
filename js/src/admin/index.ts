import app from 'flarum/admin/app';

app.initializers.add('dalao-for-you', () => {
  app.registry.for('dalao-for-you').registerSetting({
    setting: 'dalao-for-you.default',
    type: 'boolean',
    label: app.translator.trans('dalao-for-you.admin.settings.default_label'),
    help: app.translator.trans('dalao-for-you.admin.settings.default_help'),
  });
});
