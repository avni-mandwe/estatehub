DESIGN SYSTEM (reference: a modern real-estate dashboard, light blue UI)
Font: Poppins (weights 400, 500, 600). Download the font files into
app/src/assets/fonts and load them with @font-face so the app works offline.
Colors (CSS variables in assets/css/theme.css):
  --page-bg:      #E8F0FB  (soft blue-grey page background)
  --card-bg:      #FFFFFF
  --panel-bg:     #F7F9FC  (inner panels, search bars)
  --primary:      #1A7BFF  (bright blue: active nav pill, buttons, prices)
  --primary-dark: #0F63D6  (hover)
  --text:         #1C2230
  --muted:        #8A94A6
  --chip-bg:      #F0F2F6  (small tags such as 3 Beds, Pool)
  --border:       #E3E8F0
  --success: #22A06B   --danger: #E5484D
Shape and feel: large rounded corners (cards 18px, buttons and pills fully
rounded), very soft shadows, lots of white space, no hard borders.
Navbar: a white rounded bar floating at the top. The active page is a solid
blue pill with white text; the other links are grey text. Logo on the left,
search, notification and profile on the right.
Buttons: primary is a blue pill; secondary is a light grey pill.
Segmented toggle (All / Rent / Buy): a grey pill with the active option in blue.
Property card: image on top with rounded corners, a small white "For Sale" or
"For Rent" badge at the top right of the image, title in semibold, locality line
in muted grey, grey chips for beds, baths and amenities, price in bold blue,
and a heart button at the bottom right.
Filter panel: a white rounded card with a price range slider, checkbox list of
property types, and bedroom buttons (1+, 2+, 3+). The selected button is blue.
Use Bootstrap 5 for layout, but override its colors with these variables.
Never use the old navy #2B2E83.
