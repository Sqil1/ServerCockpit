const Encore = require('@symfony/webpack-encore');

if (!Encore.isRuntimeEnvironmentConfigured()) {
    Encore.configureRuntimeEnvironment(process.env.NODE_ENV || 'dev');
}

Encore
    .setOutputPath('public/build/')
    .setPublicPath('/build')
    .copyFiles({
        from: './assets/styles/images',
    })
    .addEntry('app', './assets/app.js')
    .addEntry('dashboard', './assets/dashboard.js')

    .splitEntryChunks()
    .enableSingleRuntimeChunk()
    .cleanupOutputBeforeBuild()
    .enableSourceMaps(!Encore.isProduction())
    .enableVersioning(Encore.isProduction())
    // Les polices sont déjà dans public/fonts, avec leur licence : la page d'erreur s'en sert aussi.
    .configureCssLoader((options) => {
        options.url = { filter: (url) => !url.startsWith('/fonts/') };
    })
    .enableSassLoader();

module.exports = Encore.getWebpackConfig();