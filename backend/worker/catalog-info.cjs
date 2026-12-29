'use strict';
const path = require('node:path');
const root = process.env.KRIUKARTA_ASSET_ROOT || '/var/www/html/KRIUKARTA';
const K = require(path.join(root, '10_Studio', 'rig.js'));
const out = {
  people: K.people,
  animals: K.animals,
  motions: K.motions,
  emotions: K.emo,
  views: K.views,
  wear: K.wear,
  mouths: K.mouths,
};
process.stdout.write(JSON.stringify(out));
