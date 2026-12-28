import { DurationUnit } from '../../../core/models/duration-unit';

export interface SessionOptions {
  showGreeting: boolean;
  greetingLabel: string;
  durationUnit: DurationUnit;
}

export function createSessionOptions(): SessionOptions {
  return {
    showGreeting: false,
    greetingLabel: 'SALUT',
    durationUnit: DurationUnit.MINUTE
  };
}
