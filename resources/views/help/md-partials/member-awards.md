# Member Awards Image Generator

Generate a dynamic image of a member's latest earned awards, for forum signatures and anywhere else an image link works.

## Endpoints

The identifier in each URL is the member's forum ID, optionally followed by a dash and any text, such as their rank and name. Only the number is used.

### 1. **Single-Line Award Display**
`GET /members/{identifier}/my-awards.png`

A single row of evenly centered awards on a fixed background image. Members with no awards get a "no awards" image.

`GET /members/{identifier}/my-awards-transparent.png` is the same row without the background, for placing on your own background.

---

### 2. **Award Cluster Display**
`GET /members/{identifier}/my-awards-cluster.png`

A clustered grid of award images, seven per row, scaling to the number of awards the member has, up to 14. There are no customization options.

---

### Comparison

| Feature                   | Single-Line Layout                              | Cluster Layout                            |
|---------------------------|-------------------------------------------------|-------------------------------------------|
| **Endpoint**              | `/members/{identifier}/my-awards.png`           | `/members/{identifier}/my-awards-cluster.png` |
| **Max Awards Displayed**  | Up to 4                                         | Up to 14                                  |
| **Layout**                | Horizontal row with award names                 | Grid, 7 per row                           |
| **Customization Options** | Yes                                             | No                                        |
| **Award Size**            | Fixed canvas, spacing adjusts per award count   | 60x60 pixels per award                    |
| **Spacing**               | Dynamically calculated                          | Fixed at 10 pixels between awards         |

---

## Query Arguments

Only the single-line layouts accept options. Values outside the range are adjusted to the nearest allowed value, and unknown options are ignored.

1. **`award_count`**
    - **Description**: Number of awards to display.
    - **Type**: Integer
    - **Range**: 1 to 4
    - **Default**: All of the member's awards, up to 4.

2. **`font_size`**
    - **Description**: Font size of the award labels.
    - **Type**: Integer
    - **Range**: 8 to 14
    - **Default**: 11, or 10 when four awards are shown.

---

## Caching

Images are cached for up to 24 hours on the server and 15 minutes in browsers. The cache refreshes as soon as the member's approved awards change, so a new award appears without waiting for it to expire.

---

## Example Usage

```shell
GET /members/31732-MSgt-Guybrush/my-awards-cluster.png

GET /members/31732-MSgt-Guybrush/my-awards.png?award_count=3&font_size=12
```
