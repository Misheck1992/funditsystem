import { nextSendable, type QueueItem } from "../queue";

const item = (id: number, lead_ref: string, next_at = 0): QueueItem => ({
  id,
  kind: "lead_details",
  lead_ref,
  item_ref: null,
  attempts: 0,
  next_at,
  last_error: null,
});

it("keeps each lead's order while leads interleave", () => {
  let items = [item(1, "A"), item(2, "B"), item(3, "A")];
  const order: number[] = [];
  for (let n = 0; n < 3; n++) {
    const next = nextSendable(items, new Set(), 1000)!;
    order.push(next.id);
    items = items.filter((i) => i !== next);
  }
  expect(order).toEqual([1, 2, 3]);
  expect(nextSendable([], new Set(), 1000)).toBeNull();
});

it("skips a parked lead and sends the others", () => {
  expect(nextSendable([item(1, "A"), item(2, "B"), item(3, "A")], new Set(["A"]), 1000)?.id).toBe(2);
});

it("respects back-off, and a later item of that lead waits behind it", () => {
  const items = [item(1, "A", 5000), item(2, "A"), item(3, "B")];
  expect(nextSendable(items, new Set(), 1000)?.id).toBe(3);
  expect(nextSendable(items, new Set(), 6000)?.id).toBe(1);
});

it("takes items in id order whatever order they arrive in", () => {
  expect(nextSendable([item(3, "A"), item(1, "A")], new Set(), 1000)?.id).toBe(1);
});
