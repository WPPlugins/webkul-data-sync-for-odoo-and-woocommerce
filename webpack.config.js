/**
 * Webpack Configuration
 *
 * @package Webkul_Data_Sync_For_Odoo_And_WooCommerce
 */

const path = require('path');
const MiniCssExtractPlugin = require('mini-css-extract-plugin');
const TerserPlugin = require('terser-webpack-plugin');
const CssMinimizerPlugin = require('css-minimizer-webpack-plugin');
module.exports = (env, argv) => {
  const isProduction = argv.mode === 'production';
  return {
    entry: {
      admin: './src/js/admin/index.js'
    },
    output: {
      path: path.resolve(__dirname, 'assets'),
      filename: 'js/[name].js',
      clean: false // Preserves index.php files in assets subfolders.
    },
    devtool: isProduction ? false : 'source-map',
    resolve: {
      extensions: ['.js', '.jsx', '.json', '.scss', '.css']
    },
    module: {
      rules: [{
        test: /\.(j|t)sx?$/,
        exclude: /node_modules/,
        use: {
          loader: 'babel-loader',
          options: {
            presets: [['@babel/preset-env', {
              targets: '> 0.25%, not dead'
            }]]
          }
        }
      }, {
        test: /\.(sa|sc|c)ss$/,
        use: [MiniCssExtractPlugin.loader, {
          loader: 'css-loader',
          options: {
            sourceMap: !isProduction
          }
        }, {
          loader: 'sass-loader',
          options: {
            sourceMap: !isProduction,
            api: 'modern-compiler'
          }
        }]
      }]
    },
    optimization: {
      minimize: isProduction,
      minimizer: [new TerserPlugin({
        extractComments: false,
        terserOptions: {
          format: {
            comments: /translators:/
          },
          compress: {
            drop_console: false
          },
          mangle: {
            reserved: ['__', '_n', '_nx', '_x']
          }
        }
      }), new CssMinimizerPlugin()]
    },
    plugins: [new MiniCssExtractPlugin({
      filename: 'css/[name].css'
    })],
    stats: 'minimal'
  };
};
