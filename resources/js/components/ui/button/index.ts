import type { VariantProps } from "class-variance-authority"
import { cva } from "class-variance-authority"

export { default as Button } from "./Button.vue"

export const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-all disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 shrink-0 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-[rgba(255,138,0,0.5)] focus-visible:ring-[3px] aria-invalid:ring-[rgba(185,28,28,0.2)] aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground hover:bg-[rgba(200,0,10,0.9)]",
        destructive:
          "bg-destructive text-white hover:bg-[rgba(185,28,28,0.9)] focus-visible:ring-[rgba(185,28,28,0.2)]",
        outline:
          "border bg-background shadow-xs hover:bg-accent hover:text-accent-foreground",
        secondary:
          "bg-secondary text-secondary-foreground hover:bg-[rgba(243,244,246,0.8)]",
        ghost:
          "hover:bg-accent hover:text-accent-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        "default": "h-11 px-4 py-2 has-[>svg]:px-3",
        "sm": "h-11 rounded-md gap-1.5 px-3 has-[>svg]:px-2.5",
        "lg": "h-12 rounded-md px-6 has-[>svg]:px-4",
        "icon": "size-11",
        "icon-sm": "size-11",
        "icon-lg": "size-12",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  },
)
export type ButtonVariants = VariantProps<typeof buttonVariants>
