import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Badge } from "./Badge.vue"

export const badgeVariants = cva(
  "inline-flex items-center justify-center rounded-full border px-2 py-0.5 text-xs font-medium w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 gap-1 [&>svg]:pointer-events-none focus-visible:border-ring focus-visible:ring-[rgba(255,138,0,0.5)] focus-visible:ring-[3px] aria-invalid:ring-[rgba(185,28,28,0.2)] aria-invalid:border-destructive transition-[color,box-shadow] overflow-hidden",
  {
    variants: {
      variant: {
        default:
          "border-transparent bg-primary text-primary-foreground [a&]:hover:bg-[rgba(200,0,10,0.9)]",
        secondary:
          "border-transparent bg-secondary text-secondary-foreground [a&]:hover:bg-[rgba(243,244,246,0.9)]",
        destructive:
         "border-transparent bg-destructive text-white [a&]:hover:bg-[rgba(185,28,28,0.9)] focus-visible:ring-[rgba(185,28,28,0.2)]",
        outline:
          "text-foreground [a&]:hover:bg-accent [a&]:hover:text-accent-foreground",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  },
)
export type BadgeVariants = VariantProps<typeof badgeVariants>
