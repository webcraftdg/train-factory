import { Visibility } from "../../../core/models/visibility";

export interface Exercise {
  id: number | null;
  name: string;
  description: string;
  visibility: Visibility;
  canEdit:boolean;
}

export interface Activity {
  id: number | null;
  name: string;
  description: string;
  objective: string;
  instruction: string;
  duration: string;
  hydration: boolean;
  separatorAfter: boolean;
  exercises: Exercise[];
  visibility: Visibility;
  canEdit:boolean;
}

export interface Block {
  id: number | null;
  name: string;
  description: string;
  objective: string;
  instruction: string;
  activities: Activity[];
  visibility: Visibility;
  canEdit:boolean;
}

export interface Session {
  id: number | null;
  name: string;
  description: string;
  target: string;
  duration: number;
  blocks: Block[];
  visibility: Visibility;
  createdBy:string;
  canEdit:boolean;
}

export function createExercise(): Exercise {
  return {
    id: null,
    name: '',
    description: '',
    visibility: Visibility.PRIVATE,
    canEdit: false
  };
}

export function createActivity(): Activity {
  return {
    id: null,
    name: '',
    description: '',
    objective: '',
    instruction: '',
    duration: '',
    hydration: false,
    separatorAfter: false,
    exercises: [],
    visibility: Visibility.PRIVATE,
    canEdit: false
  };
}

export function createBlock(): Block {
  return {
    id: null,
    name: '',
    description: '',
    objective: '',
    instruction: '',
    activities: [],
    visibility: Visibility.PRIVATE,
    canEdit: false
  };
}

export function createSession(): Session {
  return {
    id: null,
    name: '',
    description: '',
    target: '',
    duration:0,
    blocks: [],
    visibility: Visibility.PRIVATE,
    createdBy : '',
    canEdit: false
  };
}
