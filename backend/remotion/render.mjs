import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {bundle} from '@remotion/bundler';
import {renderMedia, selectComposition} from '@remotion/renderer';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const [, , inputPath, outputPath] = process.argv;

if (!inputPath || !outputPath) {
    console.error('Pemakaian: node render.mjs <props.json> <output.mp4>');
    process.exit(2);
}

const props = JSON.parse(fs.readFileSync(inputPath, 'utf8'));
const assetsDir = props.assetsDir;
if (assetsDir) {
    delete props.assetsDir;
}

console.log('NONU_PROGRESS ' + JSON.stringify({pct: 1, message: 'Menyiapkan bundel Remotion…'}));

const serveUrl = await bundle({
    entryPoint: path.join(__dirname, 'src/index.jsx'),
    publicDir: assetsDir || null,
    onProgress: () => {},
});

console.log('NONU_PROGRESS ' + JSON.stringify({pct: 4, message: 'Memilih komposisi React…'}));

const composition = await selectComposition({
    serveUrl,
    id: 'KriukartaEpisode',
    inputProps: props,
});

console.log('NONU_PROGRESS ' + JSON.stringify({pct: 6, message: 'Merender komposisi Remotion…'}));

await renderMedia({
    composition,
    serveUrl,
    codec: 'h264',
    outputLocation: outputPath,
    inputProps: props,
    concurrency: Math.max(1, Number(process.env.REMOTION_CONCURRENCY || 2)),
    crf: 18,
    pixelFormat: 'yuv420p',
    imageFormat: 'jpeg',
    jpegQuality: 86,
    overwrite: true,
    enforceAudioTrack: false,
    chromiumOptions: {disableWebSecurity: true},
    onProgress: ({progress, renderedFrames, encodedFrames, stitchStage}) => {
        const pct = Math.max(0, Math.min(100, Math.round(progress * 100)));
        console.log('NONU_PROGRESS ' + JSON.stringify({
            pct, renderedFrames: renderedFrames || 0, encodedFrames: encodedFrames || 0, stage: stitchStage || 'render',
        }));
    },
});

console.log('NONU_DONE ' + JSON.stringify({
    frames: composition.durationInFrames,
    width: composition.width,
    height: composition.height,
    fps: composition.fps,
}));
