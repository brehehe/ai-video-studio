import React from 'react';
import {Composition} from 'remotion';
import {KriukartaEpisode} from './KriukartaEpisode';

const defaultProps = {
    width: 1920,
    height: 1080,
    fps: 30,
    totalFrames: 30,
    durationMs: 1000,
    scenes: [],
};

export const RemotionRoot = () => {
    return (
        <Composition
            id="KriukartaEpisode"
            component={KriukartaEpisode}
            width={1920}
            height={1080}
            fps={30}
            durationInFrames={30}
            defaultProps={defaultProps}
            calculateMetadata={({props}) => ({
                durationInFrames: Math.max(1, Number(props.totalFrames) || 30),
                fps: Number(props.fps) || 30,
                width: Number(props.width) || 1920,
                height: Number(props.height) || 1080,
            })}
        />
    );
};
