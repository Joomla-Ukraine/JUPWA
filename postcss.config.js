"use strict";

const advancedPreset = require('cssnano/presets/advanced');

module.exports = {
    plugins: [
        require('postcss-sort-media-queries')({
            sort: 'mobile-first'
        }),
        require('cssnano')({
            preset: advancedPreset,
            disable: ['calc', 'zindex'],
            options: {
                discardComments: {
                    removeAll: true
                },
                discardUnused: {
                    fontFace: false,
                    keyframes: false
                }
            }
        })
    ]
};
