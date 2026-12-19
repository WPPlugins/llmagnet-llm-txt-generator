/**
 * Shared AI visibility score color bands (matches score-badge.tsx and score-hero.tsx).
 * 0–49 red, 50–89 orange, 90–100 green.
 */
export function getScoreStrokeColor(score: number): string {
  if (score >= 90) return '#22c55e';
  if (score >= 50) return '#f59e0b';
  return '#ef4444';
}

export function getScoreBandClasses(score: number): {
  pill: string;
  dot: string;
  text: string;
} {
  if (score >= 90) {
    return {
      pill: 'bg-green-50 text-green-700 border-green-200',
      dot: 'bg-green-500',
      text: 'text-green-600',
    };
  }
  if (score >= 50) {
    return {
      pill: 'bg-orange-50 text-orange-700 border-orange-200',
      dot: 'bg-orange-500',
      text: 'text-orange-600',
    };
  }
  return {
    pill: 'bg-red-50 text-red-700 border-red-200',
    dot: 'bg-red-500',
    text: 'text-red-600',
  };
}

export function clampScore(score: number): number {
  return Math.max(0, Math.min(100, Math.round(score)));
}
