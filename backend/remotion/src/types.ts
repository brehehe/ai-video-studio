export type LayerFocus = {x: number; y: number};
export type MotionWaypoint = {t: number; x: number; y: number; scale?: number; action?: string};
export type Parallax = {dir?: string; strength?: number};
export type ExpressionTransition = {from?: string; to?: string; at_progress?: number};
export type SplitScreen = {
    enabled?: boolean;
    orientation?: string;
    left_character?: string | null;
    right_character?: string | null;
    divider_style?: string;
};

export type Layer = {
    name: string;
    file: string;
    x: number;
    bottom: number;
    height: number;
    widthPct: number;
    focus: LayerFocus;
    flip?: boolean;
    posture?: string;
    motionPath?: MotionWaypoint[] | null;
    secondary?: string[];
    expression?: string;
    expressionTransition?: ExpressionTransition | null;
};

export type Line = {
    id: string;
    speaker: string;
    start: number;
    end: number;
};

export type CameraBeat = {start: number; fx: number; fy: number; scale: number};
export type FxBeat = {
    start: number;
    end: number;
    text: string;
    x: number;
    y: number;
    size: number;
    color: string;
    stroke: string;
    rotate: number;
    kind: string;
};
export type ShakeBeat = {start: number; end: number; intensity: number};
export type FlashBeat = {start: number; end: number; color: string};

export type ActionBeat = {
    type: string;
    start: number;
    end: number;
    left?: string;
    right?: string;
    target?: string;
    from?: string;
    to?: string;
    kind?: string;
    bites?: number;
};

export type Scene = {
    id: string;
    from: number;
    durationInFrames: number;
    duration: number;
    background: string;
    layers: Layer[];
    lines: Line[];
    cameraBeats: CameraBeat[];
    fxBeats: FxBeat[];
    shakeBeats: ShakeBeat[];
    flashBeats: FlashBeat[];
    actions: ActionBeat[];
    table?: boolean;
    parallax?: Parallax | null;
    environmentMotion?: string[];
    splitScreen?: SplitScreen | null;
};

export type KriukartaProps = {
    width: number;
    height: number;
    fps: number;
    totalFrames: number;
    scenes: Scene[];
};
