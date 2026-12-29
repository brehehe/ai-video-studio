import {Composition, registerRoot} from 'remotion';
import {KriukartaEpisode} from './KriukartaEpisode';
import type {KriukartaProps} from './types';

const defaultProps: KriukartaProps = {
    width: 1920,
    height: 1080,
    fps: 30,
    totalFrames: 30,
    scenes: [],
};

const Root = () => {
    return (
        <Composition
            id="KriukartaEpisode"
            component={KriukartaEpisode}
            width={defaultProps.width}
            height={defaultProps.height}
            fps={defaultProps.fps}
            durationInFrames={defaultProps.totalFrames}
            defaultProps={defaultProps}
            calculateMetadata={({props}) => ({
                width: props.width,
                height: props.height,
                fps: props.fps,
                durationInFrames: props.totalFrames,
            })}
        />
    );
};

registerRoot(Root);
